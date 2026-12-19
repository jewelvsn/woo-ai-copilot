<?php
/**
 * PHPUnit bootstrap with a minimal WordPress function shim.
 *
 * The unit suite exercises pure domain classes (scrubbing, hashing, schema
 * validation, pricing, encryption, settings, MCP tool registry) that only
 * need a handful of WordPress helpers. Integration tests that need a real
 * WordPress + WooCommerce install live under tests/Integration.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

error_reporting( E_ALL );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'WAC_VERSION' ) ) {
	define( 'WAC_VERSION', '1.0.0' );
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$GLOBALS['wac_test_options'] = array();
$GLOBALS['wac_test_filters'] = array();

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error compatible with WordPress core's public API.
	 */
	class WP_Error {
		/**
		 * @var array<string, array<int, string>>
		 */
		private array $errors = array();

		/**
		 * @var array<string, mixed>
		 */
		private array $error_data = array();

		public function __construct( string $code = '', string $message = '', mixed $data = '' ) {
			if ( '' !== $code ) {
				$this->errors[ $code ][] = $message;
				if ( '' !== $data && null !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}
		}

		/**
		 * @return array<int, string>
		 */
		public function get_error_codes(): array {
			return array_keys( $this->errors );
		}

		public function get_error_code(): string {
			$codes = $this->get_error_codes();
			return $codes[0] ?? '';
		}

		/**
		 * @return array<int, string>|string
		 */
		public function get_error_messages( string $code = '' ): array|string {
			if ( '' === $code ) {
				$all = array();
				foreach ( $this->errors as $messages ) {
					$all = array_merge( $all, $messages );
				}
				return $all;
			}

			return $this->errors[ $code ] ?? array();
		}

		public function get_error_message( string $code = '' ): string {
			$code = '' !== $code ? $code : $this->get_error_code();
			return $this->errors[ $code ][0] ?? '';
		}

		public function get_error_data( string $code = '' ): mixed {
			$code = '' !== $code ? $code : $this->get_error_code();
			return $this->error_data[ $code ] ?? null;
		}

		public function has_errors(): bool {
			return array() !== $this->errors;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( string $single, string $plural, int $number, string $domain = 'default' ): string {
		return 1 === $number ? $single : $plural;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $value, int $flags = 0, int $depth = 512 ): string|false {
		return json_encode( $value, $flags, $depth );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
		$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
		$text = strip_tags( (string) $text );
		return $remove_breaks ? (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) : trim( $text );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		$filtered = wp_strip_all_tags( $str, true );
		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', $filtered ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( mixed $value ): int {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		$GLOBALS['wac_test_filters'][ $hook_name ][ $priority ][] = $callback;
		return true;
	}
}

if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter( string $hook_name, callable $callback, int $priority = 10 ): bool {
		if ( empty( $GLOBALS['wac_test_filters'][ $hook_name ][ $priority ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['wac_test_filters'][ $hook_name ][ $priority ] as $index => $registered ) {
			if ( $registered === $callback ) {
				unset( $GLOBALS['wac_test_filters'][ $hook_name ][ $priority ][ $index ] );
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook_name, mixed $value, mixed ...$args ): mixed {
		if ( empty( $GLOBALS['wac_test_filters'][ $hook_name ] ) ) {
			return $value;
		}

		$callbacks = $GLOBALS['wac_test_filters'][ $hook_name ];
		ksort( $callbacks );

		foreach ( $callbacks as $priority_callbacks ) {
			foreach ( $priority_callbacks as $callback ) {
				$value = call_user_func_array( $callback, array_merge( array( $value ), $args ) );
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, mixed $default = false ): mixed {
		return array_key_exists( $option, $GLOBALS['wac_test_options'] )
			? $GLOBALS['wac_test_options'][ $option ]
			: $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
		$GLOBALS['wac_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $option ): bool {
		unset( $GLOBALS['wac_test_options'][ $option ] );
		return true;
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( string $scheme = 'auth' ): string {
		return 'wac-unit-test-salt-' . $scheme . '-do-not-use-in-production';
	}
}

if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles(): object {
		return (object) array(
			'roles' => array(
				'administrator' => array( 'name' => 'Administrator' ),
				'shop_manager'  => array( 'name' => 'Shop manager' ),
				'editor'        => array( 'name' => 'Editor' ),
			),
		);
	}
}
