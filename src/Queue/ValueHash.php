<?php
/**
 * Stable hashing for queue conflict detection.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValueHash {
	/**
	 * Hash a scalar, array, or null value deterministically.
	 */
	public static function make( mixed $value ): string {
		$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( ! is_string( $json ) ) {
			$json = serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}

		return hash( 'sha256', $json );
	}
}
