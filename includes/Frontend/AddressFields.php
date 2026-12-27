<?php

namespace NovaExpress\Frontend;

use NovaExpress\Api\NovaPoshtaClient;
use NovaExpress\Ttn\TtnManager;

defined( 'ABSPATH' ) || exit;

/**
 * Додає на чекаут поля вибору міста/відділення (або вулиці — для дверей)
 * та зберігає обране в сесії (для перерахунку вартості) і в метаданих
 * замовлення (сумісно з HPOS, через $order->update_meta_data()).
 */
class AddressFields {

	private NovaPoshtaClient $client;

	public function __construct( NovaPoshtaClient $client ) {
		$this->client = $client;
	}

	public function register(): void {
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'render_fields' ) );
		add_action( 'woocommerce_after_checkout_shipping_form', array( $this, 'render_fields_shipping' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_fields' ) );
		add_filter( 'woocommerce_checkout_fields', array( $this, 'make_wc_address_optional' ), 1000 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'persist_to_order' ), 10, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'log_failed_checkout' ), 9999, 2 );

		// Сумісність із блоковим чекаутом (Cart & Checkout Blocks): класичні
		// хуки вище на ньому НЕ спрацьовують, тому поля реєструються окремо
		// через офіційний Additional Checkout Fields API (WooCommerce 8.9+).
		add_action( 'woocommerce_init', array( $this, 'register_block_checkout_fields' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'sync_block_fields_to_order' ) );
	}

	/**
	 * Реєстрація полів для блокового чекауту. Через обмеження самого API
	 * (лише текстові/select-поля без живого автопідбору) тут використовується
	 * спрощений текстовий ввід міста/відділення — на класичному чекауті
	 * лишається повноцінний предиктивний пошук з assets/js/checkout.js.
	 */
	public function register_block_checkout_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'nvx/service_type',
				'label'    => __( 'Тип доставки Новою Поштою', 'wc-nova-express' ),
				'location' => 'order',
				'type'     => 'select',
				'required' => true,
				'options'  => array(
					array(
						'value' => TtnManager::SERVICE_WAREHOUSE_WAREHOUSE,
						'label' => __( 'У відділення / поштомат', 'wc-nova-express' ),
					),
					array(
						'value' => TtnManager::SERVICE_DOORS_DOORS,
						'label' => __( "Кур’єром за адресою", 'wc-nova-express' ),
					),
				),
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'nvx/city_name',
				'label'    => __( 'Місто (Нова Пошта)', 'wc-nova-express' ),
				'location' => 'order',
				'type'     => 'text',
				'required' => true,
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'nvx/warehouse_label',
				'label'    => __( 'Відділення / поштомат або вулиця, будинок, квартира', 'wc-nova-express' ),
				'location' => 'order',
				'type'     => 'text',
				'required' => true,
			)
		);
	}

	/**
	 * Значення, введені через блоковий чекаут, WooCommerce зберігає прямо
	 * в мету замовлення під ключем поля ("nvx/city_name" тощо) — тут копіюємо
	 * їх у наш стандартний набір "_nvx_*", яким користується решта плагіна
	 * (сторінка створення ТТН, автоматизації), щоб код був єдиним незалежно
	 * від типу чекауту.
	 */
	public function sync_block_fields_to_order( $order_id ): void {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$city_name  = $order->get_meta( 'nvx/city_name' );
		$warehouse  = $order->get_meta( 'nvx/warehouse_label' );
		$service    = $order->get_meta( 'nvx/service_type' );

		if ( '' === $city_name && '' === $warehouse ) {
			return; // Класичний чекаут уже зберіг дані через persist_to_order() — нема чого синхронізувати.
		}

		if ( '' !== $service ) {
			$order->update_meta_data( '_nvx_service_type', $service );
		}
		if ( '' !== $city_name && '' === $order->get_meta( '_nvx_city_name' ) ) {
			$order->update_meta_data( '_nvx_city_name', $city_name );
			$order->set_shipping_city( $city_name );
			$order->set_billing_city( $city_name );
		}
		$order->set_shipping_postcode( '' );
		$order->set_billing_postcode( '' );
		if ( '' !== $warehouse && '' === $order->get_meta( '_nvx_warehouse_label' ) ) {
			// На блоковому чекауті це просто вільний текст (без Ref) — адміну
			// доведеться підтвердити відділення на сторінці створення ТТН.
			$order->update_meta_data( '_nvx_warehouse_label', $warehouse );
			$order->set_shipping_address_1( $warehouse );
			$order->set_billing_address_1( $warehouse );
			$order->set_shipping_address_2( '' );
			$order->set_billing_address_2( '' );
		}

		$order->save();
	}

	/**
	 * Рендеримо блок завжди; видимість керує JS за обраним методом доставки Nova Express.
	 * Інакше при першому завантаженні чекауту полів немає в DOM і вони не з'являються.
	 */
	
	public function render_fields_shipping( $checkout ): void {
		$this->render_fields( $checkout );
	}

	public function render_fields( $checkout ): void {
		// Уникаємо подвійного рендеру, якщо вже виведено.
		static $rendered = false;
		if ( $rendered ) {
			return;
		}
		$rendered = true;

		echo '<div id="nvx-checkout-fields" class="nvx-checkout-box" style="display:none;">';
		echo '<h3 style="display:flex;align-items:center;margin:0 0 1em;"><img src="' . esc_url( NVX_PLUGIN_URL . 'assets/images/icon-64x64.png' ) . '" alt="" width="28" height="28" style="width:28px;height:28px;display:block;flex-shrink:0;margin-right:10px;border-radius:6px;" /><span>' . esc_html__( 'Доставка Новою Поштою (Nova Express Woo)', 'wc-nova-express' ) . '</span></h3>';

		echo '<div class="nvx-field-row">';
		echo '<p class="form-row form-row-wide" id="nvx_service_type_row">
				<label for="nvx_service_type">' . esc_html__( 'Тип доставки', 'wc-nova-express' ) . ' <abbr class="required">*</abbr></label>
				<select id="nvx_service_type" name="nvx_service_type">
					<option value="' . esc_attr( TtnManager::SERVICE_WAREHOUSE_WAREHOUSE ) . '">' . esc_html__( 'У відділення або поштомат', 'wc-nova-express' ) . '</option>
					<option value="' . esc_attr( TtnManager::SERVICE_DOORS_DOORS ) . '">' . esc_html__( 'Кур’єром за адресою', 'wc-nova-express' ) . '</option>
				</select>
			</p>';
		echo '</div>';

		echo '<p class="form-row form-row-wide" id="nvx_city_row">
				<label for="nvx_city_search">' . esc_html__( 'Місто', 'wc-nova-express' ) . ' <abbr class="required">*</abbr></label>
				<input type="text" id="nvx_city_search" autocomplete="off" placeholder="' . esc_attr__( 'Почніть вводити назву міста…', 'wc-nova-express' ) . '" />
				<input type="hidden" id="nvx_city_ref" name="nvx_city_ref" />
				<input type="hidden" id="nvx_city_name" name="nvx_city_name" />
				<div class="nvx-suggest" id="nvx_city_suggest"></div>
			</p>';

		echo '<div id="nvx_warehouse_block">
				<p class="form-row form-row-wide" id="nvx_point_type_row">
					<label for="nvx_point_type">' . esc_html__( 'Куди саме доставити', 'wc-nova-express' ) . ' <abbr class="required">*</abbr></label>
					<select id="nvx_point_type" name="nvx_point_type">
						<option value="warehouse">' . esc_html__( 'У відділення', 'wc-nova-express' ) . '</option>
						<option value="postomat">' . esc_html__( 'У поштомат', 'wc-nova-express' ) . '</option>
					</select>
				</p>
				<p class="form-row form-row-wide" id="nvx_warehouse_search_row">
					<label id="nvx_warehouse_search_label">' . esc_html__( 'Відділення', 'wc-nova-express' ) . ' <abbr class="required">*</abbr></label>
					<input type="text" id="nvx_warehouse_search" autocomplete="off" placeholder="' . esc_attr__( 'Почніть вводити назву або номер відділення…', 'wc-nova-express' ) . '" />
					<input type="hidden" id="nvx_warehouse_ref" name="nvx_warehouse_ref" />
					<input type="hidden" id="nvx_warehouse_label" name="nvx_warehouse_label" />
					<div class="nvx-suggest" id="nvx_warehouse_suggest"></div>
				</p>
			</div>';

		echo '<div id="nvx_street_block" style="display:none;">
				<p class="form-row form-row-wide">
					<label>' . esc_html__( 'Вулиця', 'wc-nova-express' ) . '</label>
					<input type="text" id="nvx_street_search" autocomplete="off" />
					<input type="hidden" id="nvx_street_ref" name="nvx_street_ref" />
					<div class="nvx-suggest" id="nvx_street_suggest"></div>
				</p>
				<p class="form-row form-row-first">
					<label>' . esc_html__( 'Будинок', 'wc-nova-express' ) . '</label>
					<input type="text" id="nvx_building_number" name="nvx_building_number" required />
				</p>
				<p class="form-row form-row-last">
					<label>' . esc_html__( 'Квартира/офіс', 'wc-nova-express' ) . '</label>
					<input type="text" id="nvx_apartment" name="nvx_apartment" />
				</p>
			</div>';

		echo '</div>';
	}

	public function validate_fields(): void {
		$settings = \NovaExpress\Admin\Settings::get_all();
		if ( "yes" === ( $settings["enable_phone_mask"] ?? "yes" ) && ! empty( $_POST["billing_phone"] ) ) {
			$digits = preg_replace( "/\D+/", "", (string) $_POST["billing_phone"] );
			if ( ! self::is_valid_ua_phone_digits( $digits ) ) {
				wc_add_notice( __( "Будь ласка, вкажіть коректний номер телефону: +38 (0XX) XXX-XX-XX", "wc-nova-express" ), "error", array( 'id' => 'billing_phone' ) );
			}
		}
		if ( ! $this->cart_has_nova_express() ) {
			return;
		}

		if ( empty( $_POST['nvx_city_ref'] ) ) {
			wc_add_notice( __( 'Будь ласка, оберіть місто доставки Новою Поштою.', 'wc-nova-express' ), 'error', array( 'id' => 'nvx_city_search' ) );
		}

		$service = sanitize_text_field( wp_unslash( $_POST['nvx_service_type'] ?? '' ) );

		if ( TtnManager::SERVICE_WAREHOUSE_WAREHOUSE === $service && empty( $_POST['nvx_warehouse_ref'] ) ) {
			$point_type = sanitize_text_field( wp_unslash( $_POST['nvx_point_type'] ?? 'warehouse' ) );
			if ( 'postomat' === $point_type ) {
				wc_add_notice( __( 'Будь ласка, оберіть поштомат.', 'wc-nova-express' ), 'error', array( 'id' => 'nvx_warehouse_search' ) );
			} else {
				wc_add_notice( __( 'Будь ласка, оберіть відділення.', 'wc-nova-express' ), 'error', array( 'id' => 'nvx_warehouse_search' ) );
			}
		}

		if ( TtnManager::SERVICE_DOORS_DOORS === $service ) {
			if ( empty( $_POST['nvx_street_ref'] ) ) {
				wc_add_notice( __( 'Будь ласка, оберіть вулицю зі списку підказок для кур\'єрської доставки.', 'wc-nova-express' ), 'error', array( 'id' => 'nvx_street_search' ) );
			}
			if ( empty( $_POST['nvx_building_number'] ) ) {
				wc_add_notice( __( 'Будь ласка, вкажіть номер будинку для кур\'єрської доставки.', 'wc-nova-express' ), 'error', array( 'id' => 'nvx_building_number' ) );
			}
		}
	}

	public function persist_to_order( \WC_Order $order, array $data ): void {
		$settings = \NovaExpress\Admin\Settings::get_all();
		if ( "yes" === ( $settings["enable_phone_mask"] ?? "yes" ) && ! empty( $_POST["billing_phone"] ) ) {
			$raw_phone = sanitize_text_field( wp_unslash( $_POST["billing_phone"] ) );
			$normalized = \NovaExpress\Helpers\Formatting::normalize_phone( $raw_phone );
			if ( "" !== $normalized ) {
				$order->set_billing_phone( "+" . $normalized );
			}
		}
		if ( empty( $_POST['nvx_city_ref'] ) ) {
			return;
		}

		$service_type    = sanitize_text_field( wp_unslash( $_POST['nvx_service_type'] ?? TtnManager::SERVICE_WAREHOUSE_WAREHOUSE ) );
		$city_name       = sanitize_text_field( wp_unslash( $_POST['nvx_city_name'] ?? '' ) );
		$warehouse_label = sanitize_text_field( wp_unslash( $_POST['nvx_warehouse_label'] ?? '' ) );
		$building        = sanitize_text_field( wp_unslash( $_POST['nvx_building_number'] ?? '' ) );
		$apartment       = sanitize_text_field( wp_unslash( $_POST['nvx_apartment'] ?? '' ) );
		$street_name     = sanitize_text_field( wp_unslash( $_POST['nvx_street_search'] ?? '' ) );

		$order->update_meta_data( '_nvx_service_type', $service_type );
		$order->update_meta_data( '_nvx_city_ref', sanitize_text_field( wp_unslash( $_POST['nvx_city_ref'] ) ) );
		$order->update_meta_data( '_nvx_city_name', $city_name );
		$point_type = sanitize_text_field( wp_unslash( $_POST['nvx_point_type'] ?? 'warehouse' ) );
		$order->update_meta_data( '_nvx_point_type', $point_type );
		$order->update_meta_data( '_nvx_warehouse_ref', sanitize_text_field( wp_unslash( $_POST['nvx_warehouse_ref'] ?? '' ) ) );
		$order->update_meta_data( '_nvx_warehouse_label', $warehouse_label );
		$order->update_meta_data( '_nvx_street_ref', sanitize_text_field( wp_unslash( $_POST['nvx_street_ref'] ?? '' ) ) );
		$order->update_meta_data( '_nvx_street_name', $street_name );
		$order->update_meta_data( '_nvx_building_number', $building );
		$order->update_meta_data( '_nvx_apartment', $apartment );

		// Оновлюємо стандартні поля адреси доставки WooCommerce, щоб вони показувалися
		// у картці замовлення, листах, PDF-накладних та чеках.
		if ( ! empty( $city_name ) ) {
			$order->set_shipping_city( $city_name );
			$order->set_billing_city( $city_name );
		}

		// Для Нової Пошти поштовий індекс сторонніх служб (наприклад, Укрпошти) не потрібен
		$order->set_shipping_postcode( '' );
		$order->set_billing_postcode( '' );

		if ( TtnManager::SERVICE_WAREHOUSE_WAREHOUSE === $service_type && ! empty( $warehouse_label ) ) {
			$order->set_shipping_address_1( $warehouse_label );
			$order->set_billing_address_1( $warehouse_label );
			$order->set_shipping_address_2( '' );
			$order->set_billing_address_2( '' );
		} elseif ( TtnManager::SERVICE_DOORS_DOORS === $service_type ) {
			$address_line = trim( $street_name . ' ' . $building );
			if ( ! empty( $address_line ) ) {
				$order->set_shipping_address_1( $address_line );
				$order->set_billing_address_1( $address_line );
			}
			if ( ! empty( $apartment ) ) {
				$apt_text = __( 'кв./офіс ', 'wc-nova-express' ) . $apartment;
				$order->set_shipping_address_2( $apt_text );
				$order->set_billing_address_2( $apt_text );
			} else {
				$order->set_shipping_address_2( '' );
				$order->set_billing_address_2( '' );
			}
		}
	}

	/**
	 * Коли обрано Nova Express — область/місто/індекс WC не потрібні
	 * (адреса йде через поля НП). Інакше WC/тема вимагають їх як для Укрпошти.
	 */
	public function make_wc_address_optional( array $fields ): array {
		if ( ! $this->cart_has_nova_express() ) {
			// Якщо обрано іншу доставку (наприклад, Укрпошта) — обов'язково вимагаємо місто та індекс
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				foreach ( array( 'city', 'postcode' ) as $key ) {
					$field_name = $group . '_' . $key;
					if ( isset( $fields[ $group ][ $field_name ] ) ) {
						$fields[ $group ][ $field_name ]['required'] = true;
					}
				}
			}
			return $fields;
		}

		// Для Нової Пошти стандартні поля адреси, міста та індексу робимо необов'язковими (приховані)
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( array( 'state', 'city', 'postcode', 'address_1', 'address_2' ) as $key ) {
				$field_name = $group . '_' . $key;
				if ( isset( $fields[ $group ][ $field_name ] ) ) {
					$fields[ $group ][ $field_name ]['required'] = false;
				}
			}
		}
		return $fields;
	}

	/**
	 * Чи обрано Nova Express.
	 *
	 * Під час надсилання форми (оформлення замовлення або update_order_review)
	 * WooCommerce викликає woocommerce_checkout_process і фільтр
	 * woocommerce_checkout_fields РАНІШЕ, ніж записує нову доставку в сесію
	 * (update_session). Тому спершу беремо доставку з самої форми
	 * ($_POST['shipping_method']), а сесію — лише якщо форма її не передала.
	 */
	private function cart_has_nova_express(): bool {
		$posted = self::posted_shipping_methods();
		if ( null !== $posted ) {
			return self::methods_include_nova_express( $posted );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}

		$chosen = WC()->session->get( 'chosen_shipping_methods' );
		if ( empty( $chosen ) || ! is_array( $chosen ) ) {
			return false;
		}

		return self::methods_include_nova_express( $chosen );
	}

	/**
	 * Доставка, передана формою чекауту, або null, якщо форма її не передавала.
	 *
	 * @return string[]|null
	 */
	public static function posted_shipping_methods(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce перевіряє WooCommerce перед цими хуками.
		if ( ! isset( $_POST['shipping_method'] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = wp_unslash( $_POST['shipping_method'] );
		$raw = is_array( $raw ) ? $raw : array( $raw );

		$methods = array();
		foreach ( $raw as $value ) {
			if ( is_scalar( $value ) ) {
				$methods[] = sanitize_text_field( (string) $value );
			}
		}

		return $methods;
	}

	/**
	 * @param array $methods ID методів доставки (наприклад, "nova_express:5").
	 */
	public static function methods_include_nova_express( array $methods ): bool {
		foreach ( $methods as $method_id ) {
			if ( is_string( $method_id ) && 0 === strpos( $method_id, 'nova_express' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Український номер: 0XXXXXXXXX (10), 380XXXXXXXXX (12) або 80XXXXXXXXX (11).
	 */
	public static function is_valid_ua_phone_digits( string $digits ): bool {
		$len = strlen( $digits );
		if ( 10 === $len ) {
			return true;
		}
		if ( 12 === $len ) {
			return true;
		}
		return 11 === $len && 0 === strpos( $digits, '80' );
	}

	/**
	 * Записує кожну невдалу спробу оформлення в журнал WooCommerce
	 * (WooCommerce → Стан → Журнали, джерело nvx-checkout): час, телефон,
	 * доставка, оплата й тексти помилок, які бачив покупець.
	 *
	 * @param array     $data   Дані форми після обробки WooCommerce.
	 * @param \WP_Error $errors Помилки перевірки WooCommerce.
	 */
	public function log_failed_checkout( $data, $errors ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$messages = array();
		if ( $errors instanceof \WP_Error ) {
			foreach ( $errors->get_error_messages() as $message ) {
				$messages[] = wp_strip_all_tags( (string) $message );
			}
		}
		if ( function_exists( 'wc_get_notices' ) ) {
			foreach ( (array) wc_get_notices( 'error' ) as $notice ) {
				$text = is_array( $notice ) ? ( $notice['notice'] ?? '' ) : $notice;
				$messages[] = wp_strip_all_tags( (string) $text );
			}
		}

		$messages = array_values( array_unique( array_filter( $messages ) ) );
		if ( empty( $messages ) ) {
			return;
		}

		$data     = is_array( $data ) ? $data : array();
		$shipping = $data['shipping_method'] ?? self::posted_shipping_methods();

		$context = array(
			'source'   => 'nvx-checkout',
			'phone'    => (string) ( $data['billing_phone'] ?? '' ),
			'name'     => trim( (string) ( $data['billing_first_name'] ?? '' ) . ' ' . (string) ( $data['billing_last_name'] ?? '' ) ),
			'shipping' => is_array( $shipping ) ? implode( ',', $shipping ) : (string) $shipping,
			'payment'  => (string) ( $data['payment_method'] ?? '' ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'nvx_city' => sanitize_text_field( wp_unslash( $_POST['nvx_city_name'] ?? '' ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'nvx_point' => sanitize_text_field( wp_unslash( $_POST['nvx_warehouse_label'] ?? '' ) ),
			// "no" — форму надіслано без JavaScript (скрипт оформлення на сторінці не спрацював).
			'ajax'     => function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ? 'yes' : 'no',
			'errors'   => $messages,
		);

		wc_get_logger()->warning(
			'Невдала спроба оформлення: ' . implode( ' | ', $messages ),
			$context
		);
	}
}
