<?php
/**
 * AI response validation.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class AIResponse {
	/**
	 * Decode a JSON response, tolerating fenced JSON but rejecting prose.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function decode( string $content ): array|WP_Error {
		$content = trim( $content );
		$content = (string) preg_replace( '/^```(?:json)?\s*/i', '', $content );
		$content = (string) preg_replace( '/\s*```$/', '', $content );

		$decoded = json_decode( $content, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'wac_invalid_ai_json', __( 'The AI provider returned invalid JSON.', 'woo-ai-copilot' ) );
		}

		return $decoded;
	}

	/**
	 * Validate the subset of JSON Schema used by this plugin.
	 *
	 * @param mixed                $data Decoded data.
	 * @param array<string, mixed> $schema JSON schema.
	 * @return true|WP_Error
	 */
	public static function validateSchema( mixed $data, array $schema, string $path = '$' ): true|WP_Error {
		$type = $schema['type'] ?? null;

		if ( is_string( $type ) ) {
			$valid = match ( $type ) {
				'object'  => is_array( $data ) && ( array() === $data || ! array_is_list( $data ) ),
				'array'   => is_array( $data ) && array_is_list( $data ),
				'string'  => is_string( $data ),
				'integer' => is_int( $data ),
				'number'  => is_int( $data ) || is_float( $data ),
				'boolean' => is_bool( $data ),
				'null'    => null === $data,
				default   => true,
			};

			if ( ! $valid ) {
				return new WP_Error( 'wac_ai_schema_type', sprintf( '%s must be %s.', $path, $type ) );
			}
		}

		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( $data, $schema['enum'], true ) ) {
			return new WP_Error( 'wac_ai_schema_enum', sprintf( '%s has an unsupported value.', $path ) );
		}

		if ( is_string( $data ) ) {
			if ( isset( $schema['maxLength'] ) && mb_strlen( $data ) > (int) $schema['maxLength'] ) {
				return new WP_Error( 'wac_ai_schema_length', sprintf( '%s is too long.', $path ) );
			}
			if ( isset( $schema['minLength'] ) && mb_strlen( $data ) < (int) $schema['minLength'] ) {
				return new WP_Error( 'wac_ai_schema_length', sprintf( '%s is too short.', $path ) );
			}
		}

		if ( is_array( $data ) && array_is_list( $data ) && isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			if ( isset( $schema['maxItems'] ) && count( $data ) > (int) $schema['maxItems'] ) {
				return new WP_Error( 'wac_ai_schema_items', sprintf( '%s has too many items.', $path ) );
			}
			foreach ( $data as $index => $item ) {
				$result = self::validateSchema( $item, $schema['items'], $path . '[' . $index . ']' );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		if ( is_array( $data ) && ! array_is_list( $data ) ) {
			$properties = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
			$required   = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();

			foreach ( $required as $key ) {
				if ( ! array_key_exists( (string) $key, $data ) ) {
					return new WP_Error( 'wac_ai_schema_required', sprintf( '%s.%s is required.', $path, $key ) );
				}
			}

			if ( isset( $schema['additionalProperties'] ) && false === $schema['additionalProperties'] ) {
				foreach ( array_keys( $data ) as $key ) {
					if ( ! isset( $properties[ $key ] ) ) {
						return new WP_Error( 'wac_ai_schema_additional', sprintf( '%s.%s is not allowed.', $path, $key ) );
					}
				}
			}

			foreach ( $properties as $key => $property_schema ) {
				if ( ! array_key_exists( $key, $data ) || ! is_array( $property_schema ) ) {
					continue;
				}
				$result = self::validateSchema( $data[ $key ], $property_schema, $path . '.' . $key );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}

		return true;
	}

	public static function estimateTokens( string $text ): int {
		return max( 1, (int) ceil( strlen( $text ) / 4 ) );
	}
}
