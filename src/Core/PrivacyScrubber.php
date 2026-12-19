<?php
/**
 * PII redaction before any external AI request.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrivacyScrubber {
	private const REDACTED = '[redacted]';

	public static function scrub( string $text ): string {
		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$text = wp_strip_all_tags( $text );
		} else {
			$text = strip_tags( $text );
		}

		$patterns = array(
			'/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i',
			'/\b(?:\+?\d[\d\s().\-]{7,}\d)\b/',
			'/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/',
			'/\b(?:order|invoice|receipt|refund|ticket)\s*(?:#|no\.?|number)?\s*[A-Z0-9][A-Z0-9\-]{2,}\b/i',
			'/\b\d{1,5}\s+[A-Z0-9.\x27\-]+(?:\s+[A-Z0-9.\x27\-]+){0,5}\s+(?:street|st|road|rd|avenue|ave|lane|ln|drive|dr|boulevard|blvd|way|court|ct|place|pl)\b/i',
		);

		$text = (string) preg_replace( $patterns, self::REDACTED, $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );

		return trim( $text );
	}

	public static function scrubSearch( string $term ): string {
		$term = self::scrub( $term );
		$term = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $term ) : $term;

		if ( function_exists( 'mb_substr' ) ) {
			$term = mb_substr( $term, 0, 64 );
		} else {
			$term = substr( $term, 0, 64 );
		}

		return trim( $term );
	}

	/**
	 * Recursively scrub string values without altering numeric IDs or booleans.
	 *
	 * @param mixed $value Value to scrub.
	 * @return mixed
	 */
	public static function scrubPayload( mixed $value ): mixed {
		if ( is_string( $value ) ) {
			return self::scrub( $value );
		}

		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				$clean[ $key ] = self::scrubPayload( $item );
			}
			return $clean;
		}

		return $value;
	}

	public static function containsPii( string $text ): bool {
		return self::scrub( $text ) !== trim( $text );
	}

	public static function limit( string $text, int $max = 5000 ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
