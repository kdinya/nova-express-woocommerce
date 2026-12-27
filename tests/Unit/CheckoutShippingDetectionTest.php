<?php
namespace NovaExpress\Tests\Unit;

use PHPUnit\Framework\TestCase;
use NovaExpress\Frontend\AddressFields;

/**
 * Регресія: під час надсилання форми доставку треба брати з $_POST,
 * а не з сесії (WooCommerce оновлює сесію вже після перевірки полів).
 */
final class CheckoutShippingDetectionTest extends TestCase {

    protected function tearDown(): void {
        unset( $_POST['shipping_method'] );
    }

    public function testNoPostedShippingReturnsNull(): void {
        unset( $_POST['shipping_method'] );
        $this->assertNull( AddressFields::posted_shipping_methods() );
    }

    public function testPostedNovaExpressIsDetected(): void {
        $_POST['shipping_method'] = array( 'nova_express:7' );
        $methods = AddressFields::posted_shipping_methods();
        $this->assertSame( array( 'nova_express:7' ), $methods );
        $this->assertTrue( AddressFields::methods_include_nova_express( $methods ) );
    }

    public function testPostedOtherMethodIsNotNovaExpress(): void {
        $_POST['shipping_method'] = array( 'ukrposhta_shipping:3' );
        $this->assertFalse( AddressFields::methods_include_nova_express( AddressFields::posted_shipping_methods() ) );
    }

    public function testPostedScalarIsAccepted(): void {
        $_POST['shipping_method'] = 'nova_express:1';
        $this->assertTrue( AddressFields::methods_include_nova_express( AddressFields::posted_shipping_methods() ) );
    }

    public function testPhoneDigitsValidation(): void {
        $this->assertTrue( AddressFields::is_valid_ua_phone_digits( '0501234567' ) );
        $this->assertTrue( AddressFields::is_valid_ua_phone_digits( '380501234567' ) );
        $this->assertTrue( AddressFields::is_valid_ua_phone_digits( '80501234567' ) );
        $this->assertFalse( AddressFields::is_valid_ua_phone_digits( '90501234567' ) );
        $this->assertFalse( AddressFields::is_valid_ua_phone_digits( '050123456' ) );
    }
}
