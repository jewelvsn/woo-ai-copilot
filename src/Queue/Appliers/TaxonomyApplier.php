<?php
/**
 * Product taxonomy applier (tags and categories). Queue-only by policy.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue\Appliers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Queue\Contracts\FieldApplierInterface;
use WP_Error;

final class TaxonomyApplier implements FieldApplierInterface {
	public function getObjectType(): string {
		return 'product';
	}

	public function getFields(): array {
		return array( 'product_tag', 'product_cat' );
	}

	public function exists( int $object_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $object_id );
		return is_object( $product ) && $product->get_id() > 0;
	}

	/**
	 * @return array<int, string>|WP_Error
	 */
	public function read( int $object_id, string $field ): mixed {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		if ( ! taxonomy_exists( $field ) ) {
			return new WP_Error( 'wac_invalid_field', __( 'The taxonomy is not available.', 'woo-ai-copilot' ) );
		}

		$terms = wp_get_object_terms( $object_id, $field, array( 'fields' => 'names' ) );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$names = array_values( array_map( 'strval', (array) $terms ) );
		sort( $names );

		return $names;
	}

	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error {
		if ( ! in_array( $field, array( 'product_tag', 'product_cat' ), true ) ) {
			return new WP_Error( 'wac_invalid_field', __( 'Unsupported taxonomy.', 'woo-ai-copilot' ) );
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return new WP_Error( 'wac_invalid_value', __( 'Taxonomy terms must be a list of names.', 'woo-ai-copilot' ) );
		}

		$names = $this->cleanNames( $value );

		if ( array() === $names ) {
			return new WP_Error( 'wac_empty_value', __( 'No valid term names were provided.', 'woo-ai-copilot' ) );
		}

		if ( count( $names ) > 10 ) {
			return new WP_Error( 'wac_value_too_long', __( 'At most 10 terms may be added at once.', 'woo-ai-copilot' ) );
		}

		return true;
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$names  = $this->cleanNames( (array) $value );
		$result = wp_set_object_terms( $object_id, $names, $field, true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		if ( ! in_array( $field, array( 'product_tag', 'product_cat' ), true ) ) {
			return new WP_Error( 'wac_invalid_field', __( 'Unsupported taxonomy.', 'woo-ai-copilot' ) );
		}

		$previous = $snapshot['value'] ?? array();
		$previous = is_array( $previous ) ? array_values( array_map( 'strval', $previous ) ) : array();

		$result = wp_set_object_terms( $object_id, $previous, $field, false );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * @param array<int, mixed> $value Raw names.
	 * @return array<int, string>
	 */
	private function cleanNames( array $value ): array {
		$names = array();

		foreach ( $value as $name ) {
			if ( ! is_string( $name ) && ! is_numeric( $name ) ) {
				continue;
			}

			$clean = trim( sanitize_text_field( (string) $name ) );
			if ( '' === $clean ) {
				continue;
			}

			if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $clean ) : strlen( $clean ) ) > 100 ) {
				continue;
			}

			$names[] = $clean;
		}

		return array_values( array_unique( $names ) );
	}
}
