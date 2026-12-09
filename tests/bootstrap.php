<?php
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', '/tmp/mock-wp/' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'NVX_PLUGIN_DIR' ) ) {
    define( 'NVX_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}

if ( file_exists( dirname( __DIR__ ) . '/vendor/autoload.php' ) ) {
    require_once dirname( __DIR__ ) . '/vendor/autoload.php';
}

spl_autoload_register(
    function ( $class ) {
        $prefix = 'NovaExpress\\';
        if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
            return;
        }
        $relative = substr( $class, strlen( $prefix ) );
        $path     = NVX_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';
        if ( file_exists( $path ) ) {
            require_once $path;
        }
    }
);

// In-memory options mock store
if ( ! isset( $GLOBALS['_mock_wp_options'] ) ) {
    $GLOBALS['_mock_wp_options'] = array();
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $option, $default = false ) {
        if ( isset( $GLOBALS['_mock_wp_options'][ $option ] ) ) {
            return $GLOBALS['_mock_wp_options'][ $option ];
        }
        return $default;
    }
}

if ( ! function_exists( 'add_option' ) ) {
    function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
        if ( isset( $GLOBALS['_mock_wp_options'][ $option ] ) ) {
            return false;
        }
        $GLOBALS['_mock_wp_options'][ $option ] = $value;
        return true;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    function update_option( $option, $value, $autoload = null ) {
        $GLOBALS['_mock_wp_options'][ $option ] = $value;
        return true;
    }
}

if ( ! function_exists( 'delete_option' ) ) {
    function delete_option( $option ) {
        if ( isset( $GLOBALS['_mock_wp_options'][ $option ] ) ) {
            unset( $GLOBALS['_mock_wp_options'][ $option ] );
            return true;
        }
        return false;
    }
}

if ( ! function_exists( 'wp_generate_uuid4' ) ) {
    function wp_generate_uuid4() {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ),
            mt_rand( 0, 0xffff ),
            mt_rand( 0, 0x0fff ) | 0x4000,
            mt_rand( 0, 0x3fff ) | 0x8000,
            mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
        );
    }
}

if ( ! function_exists( 'get_bloginfo' ) ) {
    function get_bloginfo( $show = '' ) {
        if ( 'name' === $show ) {
            return 'Nova Store';
        }
        return '';
    }
}

if ( ! function_exists( 'date_i18n' ) ) {
    function date_i18n( $format, $timestamp = null ) {
        return gmdate( $format, $timestamp ?? time() );
    }
}

if ( ! function_exists( 'wc_get_order_status_name' ) ) {
    function wc_get_order_status_name( $status ) {
        $statuses = array(
            'processing' => 'В обробці',
            'completed'  => 'Виконано',
            'pending'    => 'В очікуванні',
        );
        return isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status;
    }
}

if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( $string, $remove_breaks = false ) {
        $string = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $string );
        $string = strip_tags( $string );
        if ( $remove_breaks ) {
            $string = preg_replace( '/[\r\n\t ]+/', ' ', $string );
        }
        return trim( $string );
    }
}

if ( ! function_exists( 'wp_date' ) ) {
    function wp_date( $format, $timestamp = null ) {
        return gmdate( $format, $timestamp ?? time() );
    }
}

if ( ! class_exists( 'WC_DateTime_Mock' ) ) {
    class WC_DateTime_Mock {
        private $timestamp;
        public function __construct( $timestamp = null ) {
            $this->timestamp = $timestamp ?: 1769000000;
        }
        public function date_i18n( $format ) {
            return gmdate( $format, $this->timestamp );
        }
    }
}

if ( ! class_exists( 'WC_Order' ) ) {
    class WC_Order {
        private $id;
        private $formatted_total;
        private $meta = array();
        private $status = 'processing';
        private $total = 180.00;
        private $payment_method = 'bacs';
        private $payment_method_title = 'Накладений платіж';
        private $currency = 'UAH';
        private $billing_first_name = 'Тарас';
        private $billing_last_name = 'Шевченко';
        private $billing_phone = '0671234567';
        private $billing_email = 'taras@example.com';
        private $shipping_city = 'Київ';
        private $item_count = 2;

        public function __construct( $formatted_total = '180,00 грн.', $id = 1001 ) {
            $this->formatted_total = $formatted_total;
            $this->id = $id;
        }

        public function get_id() { return $this->id; }
        public function get_order_number() { return (string) $this->id; }
        public function get_status() { return $this->status; }
        public function set_status( $status ) { $this->status = $status; }
        public function get_total() { return $this->total; }
        public function get_payment_method_title() { return $this->payment_method_title; }
        public function get_currency() { return $this->currency; }
        public function get_date_created() { return new WC_DateTime_Mock(); }
        public function get_formatted_order_total() { return $this->formatted_total; }
        public function get_billing_first_name() { return $this->billing_first_name; }
        public function get_billing_last_name() { return $this->billing_last_name; }
        public function get_billing_email() { return $this->billing_email; }
        public function get_billing_phone() { return $this->billing_phone; }
        public function get_shipping_first_name() { return $this->billing_first_name; }
        public function get_shipping_last_name() { return $this->billing_last_name; }
        public function get_shipping_phone() { return ''; }
        public function get_shipping_address_1() { return ''; }
        public function get_shipping_city() { return $this->shipping_city; }
        public function get_item_count() { return $this->item_count; }
        public function get_items() { return array(); }

        public function get_meta( $key, $single = true, $context = 'view' ) {
            return isset( $this->meta[ $key ] ) ? $this->meta[ $key ] : '';
        }

        public function set_meta_data( $key, $value ) {
            $this->meta[ $key ] = $value;
        }

        public function save() { return true; }
    }
}

// Additional WordPress mocks for updater and packaging tests
if ( ! function_exists( 'plugin_basename' ) ) {
    function plugin_basename( $file ) {
        $file = str_replace( '\\', '/', $file );
        $parts = explode( '/', $file );
        $count = count( $parts );
        if ( $count >= 2 ) {
            return $parts[ $count - 2 ] . '/' . $parts[ $count - 1 ];
        }
        return basename( $file );
    }
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
    function plugin_dir_path( $file ) {
        return trailingslashit( dirname( $file ) );
    }
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
    function plugin_dir_url( $file ) {
        return 'https://example.com/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
    }
}

if ( ! function_exists( 'trailingslashit' ) ) {
    function trailingslashit( $string ) {
        return untrailingslashit( $string ) . '/';
    }
}

if ( ! function_exists( 'untrailingslashit' ) ) {
    function untrailingslashit( $string ) {
        return rtrim( $string, '/\\' );
    }
}

if ( ! function_exists( 'set_transient' ) ) {
    function set_transient( $transient, $value, $expiration = 0 ) {
        $GLOBALS['_mock_transients'][ $transient ] = $value;
        return true;
    }
}

if ( ! function_exists( 'get_transient' ) ) {
    function get_transient( $transient ) {
        return isset( $GLOBALS['_mock_transients'][ $transient ] ) ? $GLOBALS['_mock_transients'][ $transient ] : false;
    }
}

if ( ! function_exists( 'delete_transient' ) ) {
    function delete_transient( $transient ) {
        if ( isset( $GLOBALS['_mock_transients'][ $transient ] ) ) {
            unset( $GLOBALS['_mock_transients'][ $transient ] );
            return true;
        }
        return false;
    }
}

if ( ! function_exists( 'set_site_transient' ) ) {
    function set_site_transient( $transient, $value, $expiration = 0 ) {
        return set_transient( 'site_' . $transient, $value, $expiration );
    }
}

if ( ! function_exists( 'get_site_transient' ) ) {
    function get_site_transient( $transient ) {
        return get_transient( 'site_' . $transient );
    }
}

if ( ! function_exists( 'delete_site_transient' ) ) {
    function delete_site_transient( $transient ) {
        return delete_transient( 'site_' . $transient );
    }
}

if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( $thing ) {
        return ( $thing instanceof \WP_Error );
    }
}

if ( ! class_exists( 'WP_Error' ) ) {
    class WP_Error {
        private $code;
        private $message;
        public function __construct( $code = '', $message = '' ) {
            $this->code = $code;
            $this->message = $message;
        }
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
        public function has_errors() { return ! empty( $this->code ); }
    }
}

if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( $url ) {
        return filter_var( $url, FILTER_SANITIZE_URL );
    }
}

if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( $text ) {
        return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! function_exists( 'nl2br' ) ) {
    // Built-in PHP function, exists.
}

if ( ! function_exists( 'current_time' ) ) {
    function current_time( $type, $gmt = 0 ) {
        return ( 'mysql' === $type ) ? gmdate( 'Y-m-d H:i:s' ) : time();
    }
}

if ( ! function_exists( 'get_file_data' ) ) {
    function get_file_data( $file, $default_headers, $context = '' ) {
        $fp = fopen( $file, 'r' );
        if ( ! $fp ) {
            return array();
        }
        $file_data = fread( $fp, 8192 );
        fclose( $fp );
        $all_headers = $default_headers;
        foreach ( $default_headers as $field => $regex ) {
            if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( $regex, '/' ) . ':(.*)$/mi', $file_data, $match ) && $match[1] ) {
                $all_headers[ $field ] = trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
            } else {
                $all_headers[ $field ] = '';
            }
        }
        return $all_headers;
    }
}

// Sanitization mocks used by automation condition tests
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $key ) {
        return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
    }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $str ) {
        return trim( strip_tags( (string) $str ) );
    }
}

// Mocks for webhook request building tests
if ( ! function_exists( 'wp_http_validate_url' ) ) {
    function wp_http_validate_url( $url ) {
        return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : false;
    }
}
if ( ! function_exists( 'wp_parse_args' ) ) {
    function wp_parse_args( $args, $defaults = array() ) {
        return array_merge( (array) $defaults, is_array( $args ) ? $args : array() );
    }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $data, $options = 0, $depth = 512 ) {
        return json_encode( $data, $options, $depth );
    }
}
if ( ! function_exists( 'add_query_arg' ) ) {
    function add_query_arg( $params, $url ) {
        $sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
        return $url . $sep . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
    }
}

// Mocks for custom label rendering tests
if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( $text ) {
        return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
    }
}
if ( ! function_exists( 'wp_kses_post' ) ) {
    function wp_kses_post( $text ) {
        return (string) $text;
    }
}
if ( ! function_exists( 'wc_price' ) ) {
    function wc_price( $price, $args = array() ) {
        return number_format( (float) $price, 2, ',', ' ' ) . ' грн';
    }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = 'default' ) {
        return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
    }
}

// Mocks for admin form handlers (Settings::save*). wp_safe_redirect throws so tests never hit exit.
if ( ! class_exists( 'NVX_Test_Redirect' ) ) {
    class NVX_Test_Redirect extends \RuntimeException {}
}
if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( $cap ) { return true; }
}
if ( ! function_exists( 'check_admin_referer' ) ) {
    function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) { return 1; }
}
if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value ); }
}
if ( ! function_exists( 'esc_url_raw' ) ) {
    function esc_url_raw( $url ) { return (string) $url; }
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
    function sanitize_textarea_field( $str ) { return trim( strip_tags( (string) $str ) ); }
}
if ( ! function_exists( 'sanitize_hex_color' ) ) {
    function sanitize_hex_color( $color ) { return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $color ) ? $color : null; }
}
if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . $path; }
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
    function wp_safe_redirect( $location, $status = 302 ) { throw new NVX_Test_Redirect( (string) $location ); }
}
if ( ! function_exists( 'wp_die' ) ) {
    function wp_die( $message = '' ) { throw new \RuntimeException( 'wp_die: ' . $message ); }
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
    function wp_next_scheduled( $hook ) { return false; }
}
if ( ! function_exists( 'wp_unschedule_event' ) ) {
    function wp_unschedule_event( $timestamp, $hook ) { return true; }
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
    function wp_schedule_event( $timestamp, $recurrence, $hook ) { return true; }
}
