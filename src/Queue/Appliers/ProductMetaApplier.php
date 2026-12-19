<?php
/**
 * SEO title and meta description applier through the SEO adapter.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue\Appliers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Catalog\Seo\SeoAdapter;
use WooAICopilot\Queue\Contracts\FieldApplierInterface;
use WP_Error;

final class ProductMetaApplier implements FieldApplierInterface {
	private SeoAdapter $seo;

	public function __construct( SeoAdapter $seo ) {
		$this->seo = $seo;
	}

	public function getObjectType(): string {
		return 'product';
	}

	public function getFields(): array {
		return array( 'seo_title', 'meta_description' );
	}

	public function exists( int $object_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $object_id );
		return is_object( $product ) && $product->get_id() > 0;
	}

	public function read( int $object_id, string $field ): mixed {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		return match ( $field ) {
			'seo_title'        => $this->seo->getTitle( $object_id ),
			'meta_description' => $this->seo->getDescription( $object_id ),
			default            => new WP_Error( 'wac_invalid_field', __( 'Unsupported SEO field.', 'woo-ai-copilot' ) ),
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
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( 'seo_title' === $field ) {
			if ( $len < 5 ) {
				return new WP_Error( 'wac_value_too_short', __( 'The SEO title is too short.', 'woo-ai-copilot' ) );
			}
			if ( $len > 120 ) {
				return new WP_Error( 'wac_value_too_long', __( 'The SEO title exceeds 120 characters.', 'woo-ai-copilot' ) );
			}
			return true;
		}

		if ( 'meta_description' === $field ) {
			if ( $len < 20 ) {
				return new WP_Error( 'wac_value_too_short', __( 'The meta description is too short.', 'woo-ai-copilot' ) );
			}
			if ( $len > 300 ) {
				return new WP_Error( 'wac_value_too_long', __( 'The meta description exceeds 300 characters.', 'woo-ai-copilot' ) );
			}
			return true;
		}

		return new WP_Error( 'wac_invalid_field', __( 'Unsupported SEO field.', 'woo-ai-copilot' ) );
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$clean = sanitize_text_field( (string) $value );

		if ( 'seo_title' === $field ) {
			$this->seo->setTitle( $object_id, $clean );
		} else {
			$this->seo->setDescription( $object_id, $clean );
		}

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		$value = $snapshot['value'] ?? '';
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';

		if ( empty( $value ) ) {
			if ( 'seo_title' === $field ) {
				$this->seo->setTitle( $object_id, '' );
			} else {
				$this->seo->setDescription( $object_id, '' );
			}
			return true;
		}

		$written = $this->write( $object_id, $field, $value );
		return is_wp_error( $written ) ? $written : true;
	}
}
