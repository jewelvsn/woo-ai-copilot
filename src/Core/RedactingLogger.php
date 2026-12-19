<?php
/**
 * Redacting logger. Never accepts prompt bodies as log context.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RedactingLogger {
	private const SENSITIVE_KEYS = array( 'key', 'token', 'secret', 'authorization', 'password', 'prompt', 'email', 'phone', 'address' );

	public function debug( string $message, array $context = array() ): void {
		$this->log( 'debug', $message, $context );
	}

	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	public function log( string $level, string $message, array $context = array() ): void {
		$context = $this->redact( $context );
		$message = PrivacyScrubber::limit( $message, 1000 );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'wac_error', $level, $message, $context );
		}

		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			if ( is_object( $logger ) && method_exists( $logger, 'log' ) ) {
				$logger->log(
					$level,
					$message . ( $context ? ' ' . $this->encode( $context ) : '' ),
					array( 'source' => 'woo-ai-copilot' )
				);
				return;
			}
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'woo-ai-copilot: ' . $message . ' ' . $this->encode( $context ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	private function redact( array $context ): array {
		$clean = array();

		foreach ( $context as $key => $value ) {
			$lower = strtolower( (string) $key );
			$is_sensitive = false;

			foreach ( self::SENSITIVE_KEYS as $sensitive ) {
				if ( str_contains( $lower, $sensitive ) ) {
					$is_sensitive = true;
					break;
				}
			}

			if ( $is_sensitive ) {
				$clean[ $key ] = '[redacted]';
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = $this->redact( $value );
			} elseif ( is_scalar( $value ) ) {
				$clean[ $key ] = PrivacyScrubber::limit( (string) $value, 500 );
			}
		}

		return $clean;
	}

	private function encode( array $context ): string {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $context ) : json_encode( $context );
		return is_string( $json ) ? $json : '{}';
	}
}
