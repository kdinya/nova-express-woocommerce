<?php
namespace NovaExpress\Tests\Unit;

use PHPUnit\Framework\TestCase;
use NovaExpress\Automation\OrderFieldConditions;

final class OrderFieldConditionsTest extends TestCase {

    private function order(): \WC_Order {
        $order = new \WC_Order( '200,00 грн.', 555 );
        $order->set_meta_data( '_ukrposhta_ttn', '0503512345678' );
        $order->set_meta_data( '_hidden_only', 'secret-value' );
        return $order;
    }

    public function testResolveMetaFlatAndGetter(): void {
        $order = $this->order();
        $this->assertSame( '0503512345678', OrderFieldConditions::resolve( $order, '_ukrposhta_ttn' ) );
        $this->assertSame( '0503512345678', OrderFieldConditions::resolve( $order, 'meta:_ukrposhta_ttn' ) );
        // Без «_» — fallback на «_ключ».
        $this->assertSame( 'secret-value', OrderFieldConditions::resolve( $order, 'hidden_only' ) );
        $this->assertSame( '0671234567', OrderFieldConditions::resolve( $order, 'billing_phone' ) );
        $this->assertSame( '7', OrderFieldConditions::resolve( $order, 'n_p_status', array( 'n_p_status' => '7' ) ) );
        $this->assertSame( '', OrderFieldConditions::resolve( $order, '_missing' ) );
    }

    public function testCompareOperators(): void {
        $this->assertTrue( OrderFieldConditions::compare( '', 'empty', '' ) );
        $this->assertTrue( OrderFieldConditions::compare( '  ', 'empty', '' ) );
        $this->assertTrue( OrderFieldConditions::compare( 'x', 'not_empty', '' ) );
        $this->assertTrue( OrderFieldConditions::compare( 'Укрпошта', 'equals', 'укрпошта' ) );
        $this->assertTrue( OrderFieldConditions::compare( 'Укрпошта', 'not_equals', 'Нова' ) );
        $this->assertTrue( OrderFieldConditions::compare( 'Доставка Укрпошта', 'contains', 'УКР' ) );
        $this->assertFalse( OrderFieldConditions::compare( 'Доставка Укрпошта', 'not_contains', 'укр' ) );
        $this->assertTrue( OrderFieldConditions::compare( '0503512345678', 'starts_with', '0503' ) );
        $this->assertFalse( OrderFieldConditions::compare( 'abc', 'unknown', 'a' ) );
    }

    public function testEvaluateAndOr(): void {
        $order = $this->order();
        $and = array(
            array( 'field' => '_ukrposhta_ttn', 'op' => 'not_empty', 'value' => '' ),
            array( 'field' => '_missing', 'op' => 'not_empty', 'value' => '' ),
        );
        $this->assertFalse( OrderFieldConditions::evaluate( $and, 'and', $order )['pass'] );
        $this->assertTrue( OrderFieldConditions::evaluate( $and, 'or', $order )['pass'] );
        $this->assertTrue( OrderFieldConditions::evaluate( array(), 'and', $order )['pass'] );
    }

    public function testSanitizeCustomFields(): void {
        $out = OrderFieldConditions::sanitize_custom_fields(
            '[{"name":"ukr ttn<>","key":"_ukrposhta_ttn"},{"name":"","key":"meta:_x"},{"name":"a","key":""}]'
        );
        $this->assertSame(
            array(
                array( 'name' => 'ukrttn', 'key' => '_ukrposhta_ttn' ),
                array( 'name' => '_x', 'key' => 'meta:_x' ),
            ),
            $out
        );
    }
}
