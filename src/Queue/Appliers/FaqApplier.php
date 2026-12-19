<?php
/**
 * Product FAQ applier (stored in _wac_faq).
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

final class FaqApplier implements FieldApplierInterface {
	public const META_KEY = '_wac_faq';

	public function getObjectType(): string {
		return 'product';
	}

	public function getFields(): array {
		return array( 'faq' );
	}

	public function exists( int $object_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $object_id );
		return is_object( $product ) && $product->get_id() > 0;
	}

	/**
	 * @return array<int, array{question: string, answer: string}>|WP_Error
	 */
	public function read( int $object_id, string $field ): mixed {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		$raw = get_post_meta( $object_id, self::META_KEY, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$items = array();
		foreach ( $decoded as $item ) {
			if ( is_array( $item ) && isset( $item['question'], $item['answer'] ) ) {
				$items[] = array(
					'question' => (string) $item['question'],
					'answer'   => (string) $item['answer'],
				);
			}
		}

		return $items;
	}

	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product does not exist.', 'woo-ai-copilot' ) );
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return new WP_Error( 'wac_invalid_value', __( 'The FAQ must be a list of question and answer pairs.', 'woo-ai-copilot' ) );
		}

		if ( count( $value ) > 8 ) {
			return new WP_Error( 'wac_value_too_long', __( 'The FAQ may contain at most 8 entries.', 'woo-ai-copilot' ) );
		}

		foreach ( $value as $item ) {
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'wac_invalid_value', __( 'Each FAQ entry must have a question and answer.', 'woo-ai-copilot' ) );
			}

			$question = isset( $item['question'] ) ? trim( wp_strip_all_tags( (string) $item['question'] ) ) : '';
			$answer   = isset( $item['answer'] ) ? trim( wp_strip_all_tags( (string) $item['answer'] ) ) : '';

			if ( '' === $question || '' === $answer ) {
				return new WP_Error( 'wac_invalid_value', __( 'Each FAQ entry needs a non-empty question and answer.', 'woo-ai-copilot' ) );
			}

			if ( $this->length( $question ) > 250 || $this->length( $answer ) > 1000 ) {
				return new WP_Error( 'wac_value_too_long', __( 'An FAQ entry exceeds the allowed length.', 'woo-ai-copilot' ) );
			}
		}

		return true;
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$clean = array();
		foreach ( (array) $value as $item ) {
			$clean[] = array(
				'question' => sanitize_text_field( (string) $item['question'] ),
				'answer'   => sanitize_textarea_field( (string) $item['answer'] ),
			);
		}

		update_post_meta( $object_id, self::META_KEY, (string) wp_json_encode( $clean ) );

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ) );
		}

		$value = $snapshot['value'] ?? array();

		if ( is_array( $value ) && array() !== $value ) {
			$written = $this->write( $object_id, $field, $value );
			return is_wp_error( $written ) ? $written : true;
		}

		delete_post_meta( $object_id, self::META_KEY );

		return true;
	}

	private function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
