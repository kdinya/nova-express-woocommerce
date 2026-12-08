<?php

namespace NovaExpress\Automation;

defined( 'ABSPATH' ) || exit;

/**
 * Довільні поля замовлення для вебхуків + умови відправки.
 *
 * Ключ поля може бути:
 *  - плоским ключем вебхука n_p_* (значення поточної події);
 *  - стандартним полем WooCommerce (billing_phone, shipping_city, customer_note, payment_method тощо);
 *  - мета-полем замовлення (як є або з префіксом «meta:»; якщо без «_» нічого не знайдено — пробуємо «_ключ»).
 */
class OrderFieldConditions {

	/** Оператори умов => підпис для UI. */
	public static function operators(): array {
		return array(
			'not_empty'    => 'не порожнє',
			'empty'        => 'порожнє',
			'equals'       => 'дорівнює',
			'not_equals'   => 'не дорівнює',
			'contains'     => 'містить',
			'not_contains' => 'не містить',
			'starts_with'  => 'починається з',
		);
	}

	/** Оператори, яким не потрібне значення для порівняння. */
	public static function valueless_operators(): array {
		return array( 'empty', 'not_empty' );
	}

	/** Стандартні поля замовлення, що читаються геттерами WC_Order, а не з мета. */
	private const ORDER_GETTERS = array(
		'customer_note',
		'payment_method',
		'payment_method_title',
		'status',
		'total',
		'currency',
		'order_number',
		'customer_id',
		'shipping_method',
		'transaction_id',
	);

	public static function sanitize_key_name( $key ): string {
		return (string) preg_replace( '/[^a-zA-Z0-9_\-:.\/]/', '', (string) $key );
	}

	public static function sanitize_param_name( $name ): string {
		return (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $name );
	}

	/**
	 * Нормалізує список додаткових полів: [ ['name' => ..., 'key' => ...], ... ].
	 * Порожня назва параметра = використовується сам ключ поля.
	 */
	public static function sanitize_custom_fields( $raw ): array {
		$raw = self::decode_list( $raw );
		$out = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key = self::sanitize_key_name( $row['key'] ?? '' );
			if ( '' === $key ) {
				continue;
			}
			$name = self::sanitize_param_name( $row['name'] ?? '' );
			if ( '' === $name ) {
				$name = self::sanitize_param_name( preg_replace( '/^meta:/', '', $key ) );
			}
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'name' => $name,
				'key'  => $key,
			);
		}
		return array_slice( $out, 0, 30 );
	}

	/**
	 * Нормалізує умови: [ ['field' => ..., 'op' => ..., 'value' => ...], ... ].
	 */
	public static function sanitize_conditions( $raw ): array {
		$raw = self::decode_list( $raw );
		$ops = array_keys( self::operators() );
		$out = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$field = self::sanitize_key_name( $row['field'] ?? '' );
			$op    = sanitize_key( (string) ( $row['op'] ?? '' ) );
			if ( '' === $field || ! in_array( $op, $ops, true ) ) {
				continue;
			}
			$value = in_array( $op, self::valueless_operators(), true )
				? ''
				: sanitize_text_field( (string) ( $row['value'] ?? '' ) );
			$out[] = array(
				'field' => $field,
				'op'    => $op,
				'value' => $value,
			);
		}
		return array_slice( $out, 0, 20 );
	}

	public static function sanitize_logic( $raw ): string {
		return 'or' === strtolower( (string) $raw ) ? 'or' : 'and';
	}

	/**
	 * Значення поля замовлення як рядок.
	 *
	 * @param array<string,string> $flat Плоскі значення n_p_* поточної події.
	 */
	public static function resolve( \WC_Order $order, string $key, array $flat = array() ): string {
		$key = trim( $key );
		if ( '' === $key ) {
			return '';
		}

		if ( array_key_exists( $key, $flat ) ) {
			return self::stringify( $flat[ $key ] );
		}

		if ( 0 === strpos( $key, 'meta:' ) ) {
			return self::meta( $order, substr( $key, 5 ) );
		}

		$is_address = (bool) preg_match( '/^(billing|shipping)_[a-z0-9_]+$/', $key );
		if ( ( $is_address || in_array( $key, self::ORDER_GETTERS, true ) ) && is_callable( array( $order, 'get_' . $key ) ) ) {
			$value = self::stringify( call_user_func( array( $order, 'get_' . $key ) ) );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return self::meta( $order, $key );
	}

	/**
	 * Перевіряє умови. Порожній список = умови виконані.
	 *
	 * @return array{pass:bool, details:string[]}
	 */
	public static function evaluate( array $conditions, string $logic, \WC_Order $order, array $flat = array() ): array {
		$conditions = self::sanitize_conditions( $conditions );
		if ( empty( $conditions ) ) {
			return array(
				'pass'    => true,
				'details' => array(),
			);
		}

		$logic   = self::sanitize_logic( $logic );
		$labels  = self::operators();
		$results = array();
		$details = array();

		foreach ( $conditions as $cond ) {
			$actual    = self::resolve( $order, $cond['field'], $flat );
			$ok        = self::compare( $actual, $cond['op'], $cond['value'] );
			$results[] = $ok;
			$details[] = sprintf(
				'%s %s %s%s → %s',
				$cond['field'],
				$labels[ $cond['op'] ],
				in_array( $cond['op'], self::valueless_operators(), true ) ? '' : '«' . $cond['value'] . '» ',
				'(зараз: «' . ( function_exists( 'mb_substr' ) ? mb_substr( $actual, 0, 60 ) : substr( $actual, 0, 60 ) ) . '»)',
				$ok ? 'так' : 'ні'
			);
		}

		$pass = ( 'or' === $logic ) ? in_array( true, $results, true ) : ! in_array( false, $results, true );

		return array(
			'pass'    => $pass,
			'details' => $details,
		);
	}

	public static function compare( string $actual, string $op, string $expected ): bool {
		$a = self::lower( trim( $actual ) );
		$e = self::lower( trim( $expected ) );

		switch ( $op ) {
			case 'empty':
				return '' === $a;
			case 'not_empty':
				return '' !== $a;
			case 'equals':
				return $a === $e;
			case 'not_equals':
				return $a !== $e;
			case 'contains':
				return '' !== $e && false !== strpos( $a, $e );
			case 'not_contains':
				return '' === $e || false === strpos( $a, $e );
			case 'starts_with':
				return '' !== $e && 0 === strpos( $a, $e );
		}
		return false;
	}

	private static function meta( \WC_Order $order, string $key ): string {
		$key = trim( $key );
		if ( '' === $key ) {
			return '';
		}
		$value = self::stringify( $order->get_meta( $key ) );
		if ( '' === $value && '_' !== $key[0] ) {
			$value = self::stringify( $order->get_meta( '_' . $key ) );
		}
		return $value;
	}

	private static function stringify( $value ): string {
		if ( null === $value || false === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( is_object( $value ) && method_exists( $value, '__toString' ) ) {
			return (string) $value;
		}
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value ) : json_encode( $value );
		return is_string( $json ) ? $json : '';
	}

	private static function lower( string $s ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	private static function decode_list( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = trim( $raw );
			if ( '' === $raw ) {
				return array();
			}
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? array_values( $decoded ) : array();
		}
		return is_array( $raw ) ? array_values( $raw ) : array();
	}
}
