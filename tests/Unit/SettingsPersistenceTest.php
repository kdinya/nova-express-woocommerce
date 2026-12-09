<?php

namespace NovaExpress\Tests\Unit;

use NovaExpress\Admin\Settings;
use PHPUnit\Framework\TestCase;

/**
 * Регресія: кожна вкладка налаштувань зберігає ЛИШЕ свої поля.
 * Раніше збереження вкладки «Налаштування» скидало шаблон етикетки
 * (усі «Показувати…» → «ні», порожня етикетка при друку) та колір інтерфейсу.
 */
class SettingsPersistenceTest extends TestCase {

	private function settings(): Settings {
		return ( new \ReflectionClass( Settings::class ) )->newInstanceWithoutConstructor();
	}

	private function custom_label_template(): array {
		return array(
			'label_width'                  => 120,
			'label_height'                 => 80,
			'label_margin_top'             => 3,
			'label_margin_sides'           => 4,
			'label_font_size'              => 'large',
			'label_align'                  => 'left',
			'label_ttn_font_size'          => 30,
			'label_barcode_height'         => 70,
			'label_item_spacing'           => 5,
			'label_show_barcode'           => 'yes',
			'label_show_ttn'               => 'yes',
			'label_show_recipient_name'    => 'yes',
			'label_show_recipient_phone'   => 'no',
			'label_show_recipient_address' => 'yes',
			'label_show_order_number'      => 'yes',
			'label_show_order_items'       => 'yes',
			'label_show_order_total'       => 'yes',
			'label_custom_note'            => 'Обережно, скло',
		);
	}

	private function main_form_post(): array {
		return array(
			'api_key'              => '',
			'sender_city_ref'      => 'city-ref',
			'sender_city_name'     => 'Київ',
			'sender_last_name'     => 'Шевченко',
			'sender_first_name'    => 'Тарас',
			'sender_middle_name'   => '',
			'sender_phone'         => '380501234567',
			'sender_warehouse_ref' => 'wh-ref',
			'polling_interval'     => '30',
			'webhook_url'          => 'https://example.com/hook',
			'default_service'      => 'warehouse_warehouse',
			'default_payer'        => 'Recipient',
			'description_template' => 'Замовлення №{order_number}',
			'enable_phone_mask'    => '1',
		);
	}

	private function call( string $method, array $post ): void {
		$_POST = $post;
		try {
			$this->settings()->{$method}();
			$this->fail( $method . '() мав завершитися редиректом.' );
		} catch ( \NVX_Test_Redirect $e ) {
			$this->assertNotEmpty( $e->getMessage() );
		} finally {
			$_POST = array();
		}
	}

	protected function setUp(): void {
		$GLOBALS['_mock_wp_options'] = array();
		update_option(
			'nvx_settings',
			array_merge(
				$this->custom_label_template(),
				array(
					'api_key'                 => 'saved-key',
					'sender_counterparty_ref' => 'cp-ref',
					'sender_contact_ref'      => 'contact-ref',
					'sender_last_name'        => 'Шевченко',
					'sender_first_name'       => 'Тарас',
					'sender_middle_name'      => '',
					'sender_phone'            => '380501234567',
					'sender_street_ref'       => 'street-ref',
					'sender_building'         => '12',
					'admin_primary_color'     => '#123456',
				)
			)
		);
	}

	public function test_saving_main_settings_keeps_label_template(): void {
		$this->call( 'save', $this->main_form_post() );
		$saved = get_option( 'nvx_settings' );
		foreach ( $this->custom_label_template() as $key => $value ) {
			$this->assertSame( $value, $saved[ $key ], "Збереження «Налаштувань» змінило {$key}" );
		}
		$tpl = Settings::get_label_template();
		$this->assertTrue( $tpl['show_ttn'] );
		$this->assertTrue( $tpl['show_barcode'] );
		$this->assertTrue( $tpl['show_recipient_name'] );
	}

	public function test_saving_main_settings_keeps_appearance_and_hidden_fields(): void {
		$this->call( 'save', $this->main_form_post() );
		$saved = get_option( 'nvx_settings' );
		$this->assertSame( '#123456', $saved['admin_primary_color'] );
		$this->assertSame( 'saved-key', $saved['api_key'], 'Порожнє поле API-ключа не повинно стирати збережений ключ' );
		$this->assertSame( 'street-ref', $saved['sender_street_ref'] );
		$this->assertSame( '12', $saved['sender_building'] );
		$this->assertSame( 'https://example.com/hook', $saved['webhook_url'] );
		$this->assertSame( 'Київ', $saved['sender_city_name'] );
	}

	public function test_saving_label_template_keeps_main_settings(): void {
		$post = array( 'label_width' => '100', 'label_height' => '150', 'label_show_ttn' => '1', 'label_show_barcode' => '1' );
		$this->call( 'save_label_template', $post );
		$saved = get_option( 'nvx_settings' );
		$this->assertSame( 'saved-key', $saved['api_key'] );
		$this->assertSame( 'cp-ref', $saved['sender_counterparty_ref'] );
		$this->assertSame( '#123456', $saved['admin_primary_color'] );
		$this->assertSame( 'yes', $saved['label_show_ttn'] );
		$this->assertSame( 'no', $saved['label_show_recipient_name'], 'Знята галочка в шаблоні має зберігатися як «ні»' );
	}

	public function test_saving_appearance_keeps_everything_else(): void {
		$this->call( 'save_appearance', array( 'admin_primary_color' => '#abcdef' ) );
		$saved = get_option( 'nvx_settings' );
		$this->assertSame( '#abcdef', $saved['admin_primary_color'] );
		$this->assertSame( 'saved-key', $saved['api_key'] );
		foreach ( $this->custom_label_template() as $key => $value ) {
			$this->assertSame( $value, $saved[ $key ] );
		}
	}

	public function test_every_saved_key_survives_main_settings_save(): void {
		$before = get_option( 'nvx_settings' );
		$this->call( 'save', $this->main_form_post() );
		$after = get_option( 'nvx_settings' );
		foreach ( array_keys( $before ) as $key ) {
			$this->assertArrayHasKey( $key, $after, "Ключ {$key} зник після збереження «Налаштувань»" );
		}
	}
}
