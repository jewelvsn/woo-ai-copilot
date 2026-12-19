<?php
/**
 * Image alt text applier. Snapshots the attachment record (R20).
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

final class AltTextApplier implements FieldApplierInterface {
	public function getObjectType(): string {
		return 'product';
	}

	public function getFields(): array {
		return array( 'alt_text' );
	}

	public function exists( int $object_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $object_id );
		return is_object( $product ) && $product->get_id() > 0;
	}

	/**
	 * @return array{attachment_id: int, alt: string}|WP_Error
	 */
	public function read( int $object_id, string $field ): mixed {
		$product = $this->product( $object_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$attachment_id = (int) $product->get_image_id();
		if ( $attachment_id <= 0 ) {
			return new WP_Error( 'wac_no_image', __( 'The product has no featured image to describe.', 'woo-ai-copilot' ) );
		}

		return array(
			'attachment_id' => $attachment_id,
			'alt'           => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
		);
	}

	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error {
		$product = $this->product( $object_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		if ( (int) $product->get_image_id() <= 0 ) {
			return new WP_Error( 'wac_no_image', __( 'The product has no featured image to describe.', 'woo-ai-copilot' ) );
		}

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'wac_invalid_value', __( 'The alt text must be text.', 'woo-ai-copilot' ) );
		}

		$text = trim( wp_strip_all_tags( $value ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( $len < 3 ) {
			return new WP_Error( 'wac_value_too_short', __( 'The alt text is too short.', 'woo-ai-copilot' ) );
		}

		if ( $len > 200 ) {
			return new WP_Error( 'wac_value_too_long', __( 'The alt text exceeds 200 characters.', 'woo-ai-copilot' ) );
		}

		return true;
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$product = $this->product( $object_id );
		if ( is_wp_error( $product ) ) {
			return $product;
		}

		$attachment_id = (int) $product->get_image_id();
		$clean         = sanitize_text_field( (string) $value );

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $clean );

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		$state = $snapshot['value'] ?? null;
		if ( ! is_array( $state ) ) {
			return new WP_Error( 'wac_invalid_snapshot', __( 'The alt text snapshot is invalid.', 'woo-ai-copilot' ) );
		}

		$attachment_id = (int) ( $state['attachment_id'] ?? 0 );
		$alt           = (string) ( $state['alt'] ?? '' );

		if ( $attachment_id <= 0 || ! get_post( $attachment_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The image attachment no longer exists.', 'woo-ai-copilot' ) );
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );

		return true;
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
}
