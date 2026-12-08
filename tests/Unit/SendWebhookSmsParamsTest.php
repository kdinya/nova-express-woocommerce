<?php
namespace NovaExpress\Tests\Unit;

use PHPUnit\Framework\TestCase;
use NovaExpress\Automation\Action\SendWebhookAction;

final class SendWebhookSmsParamsTest extends TestCase {

    public function testRecipientNameIsLastThenFirstName(): void {
        $order = new \WC_Order( '180,00 грн.', 77 );
        $this->assertSame( 'Шевченко Тарас', SendWebhookAction::recipient_name( $order ) );
    }

    public function testSmsModeSendsNameNumberAndText(): void {
        $order  = new \WC_Order( '180,00 грн.', 77 );
        $action = new SendWebhookAction();
        $req    = $action->prepare_request(
            $order,
            array(
                'webhook_url'  => 'https://hook.example.test/sms',
                'payload_mode' => 'sms',
                'sms_template' => 'Замовлення №{order_number}',
            ),
            array( 'waybill_number' => '20450000000001', 'status_text' => 'Прибув', 'status_code' => '7' )
        );

        $this->assertArrayNotHasKey( 'error', $req );
        $this->assertSame( 'get', $req['method'] );
        $this->assertArrayHasKey( 'n_p_sms', $req['params'] );
        $this->assertArrayHasKey( 'n_p_number', $req['params'] );
        $this->assertSame( 'Шевченко Тарас', $req['params']['n_p_name'] );
        $this->assertStringContainsString( 'n_p_name=', $req['url'] );
    }
}
