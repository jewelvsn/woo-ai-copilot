<?php
/**
 * Product title, short description, and description applier.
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

final class ProductCopyApplier implements FieldApplierInterface {
	public function getObjectType(): string {
		return 'product';
	}

	public function getFields(): array {
		return array( 'post_title', 'post_excerpt', 'post_content' );
	}

	public function exists( int $object_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $object_id );
		return is_object( $product ) && $product->get_id() > 0;
	}

	public function read( int $object_id, string $field ): mixed {
		$product = $this->product( $object_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		return match ( $field ) {
			'post_title'   => (string) $product->get_name(),
			'post_excerpt' => (string) $product->get_short_description(),
			'post_content' => (string) $product->get_description(),
			default        => new WP_Error( 'wac_invalid_field', __( 'Unsupported product field.', 'woo-ai-copilot' ) ),
		};
	}

	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product does not exist.', 'woo-ai-copilot' ) );
		}

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'wac_invalid_value', __( 'The proposed value must be text.', 'woo-ai-copilot' ) );
		}

		$text = trim( wp_strip_all_tags( $value ) );
		if ( '' === $text ) {
			return new WP_Error( 'wac_empty_value', __( 'The proposed value is empty.', 'woo-ai-copilot' ) );
		}

		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		$max = match ( $field ) {
			'post_title'   => 200,
			'post_excerpt' => 2000,
			'post_content' => 20000,
			default        => 0,
		};

		if ( 0 === $max ) {
			return new WP_Error( 'wac_invalid_field', __( 'Unsupported product field.', 'woo-ai-copilot' ) );
		}

		if ( $length > $max ) {
			return new WP_Error(
				'wac_value_too_long',
				sprintf(
					/* translators: %d: maximum characters */
					__( 'The proposed value exceeds the %d character limit.', 'woo-ai-copilot' ),
					$max
				)
			);
		}

		return true;
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$product = $this->product( $object_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$clean = $this->sanitize( $field, (string) $value );

		match ( $field ) {
			'post_title'   => $product->set_name( $clean ),
			'post_excerpt' => $product->set_short_description( $clean ),
			'post_content' => $product->set_description( $clean ),
		};

		$product->save();

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		$value = $snapshot['value'] ?? '';

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'wac_invalid_snapshot', __( 'The snapshot value is invalid.', 'woo-ai-copilot' ) );
		}

		$written = $this->write( $object_id, $field, $value );
		return is_wp_error( $written ) ? $written : true;
	}

	/**
	 * @return \WC_Product|WP_Error
	 */
	private function product( int $object_id ): mixed {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'wac_woocommerce_missing', __( 'WooCommerce is not available.', 'woo-ai-copilot' ) );
		}

		$product = wc_get_product( $object_id );
		if ( ! is_object( $product ) || $product->get_id() <= 0 ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		return $product;
	}

	private function sanitize( string $field, string $value ): string {
		return match ( $field ) {
			'post_title'   => sanitize_text_field( $value ),
			'post_excerpt' => wp_kses_post( $value ),
			'post_content' => wp_kses_post( $value ),
			default        => '',
		};
	}
}
