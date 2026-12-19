<?php
/**
 * Shared behaviour for admin REST controllers.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WP_Error;
use WP_REST_Request;

abstract class BaseController {
	protected Settings $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * @return true|WP_Error
	 */
	public function permission(): true|WP_Error {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return new WP_Error( 'wac_rest_unauthenticated', __( 'You must be signed in to use the AI Copilot.', 'woo-ai-copilot' ), array( 'status' => 401 ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new WP_Error( 'wac_rest_forbidden', __( 'You do not have permission to manage the AI Copilot.', 'woo-ai-copilot' ), array( 'status' => 403 ) );
		}

		/**
		 * Filter whether the current user may use the AI Copilot REST API.
		 *
		 * @param bool $allowed Whether the current user has access.
		 */
		$allowed = (bool) apply_filters( 'wac_rest_user_can_access', $this->settings->userCanAccess() );

		if ( ! $allowed ) {
			return new WP_Error( 'wac_rest_forbidden', __( 'Your role does not have access to the AI Copilot.', 'woo-ai-copilot' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * @return array{per_page: int, page: int}
	 */
	protected function pagination( WP_REST_Request $request ): array {
		return array(
			'per_page' => max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?? 20 ) ) ),
			'page'     => max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) ),
		);
	}

	/**
	 * @param mixed $value Raw list.
	 * @return array<int, int>
	 */
	protected function intList( mixed $value, int $max = 500 ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_slice(
			array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ),
			0,
			max( 1, $max )
		);
	}

	/**
	 * @param mixed $value Raw list.
	 * @return array<int, string>
	 */
	protected function stringList( mixed $value, int $max = 50 ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();
		foreach ( array_slice( $value, 0, max( 1, $max ) ) as $item ) {
			if ( ! is_string( $item ) && ! is_numeric( $item ) ) {
				continue;
			}

			$clean = sanitize_text_field( (string) $item );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Human label for a queue or snapshot row.
	 */
	protected function objectLabel( string $object_type, int $object_id ): string {
		if ( 'product' === $object_type ) {
			$title = function_exists( 'get_the_title' ) ? (string) get_the_title( $object_id ) : '';
			return '' !== $title ? $title : sprintf(
				/* translators: %d: product id */
				__( 'Product #%d', 'woo-ai-copilot' ),
				$object_id
			);
		}

		if ( 'review' === $object_type ) {
			$comment = function_exists( 'get_comment' ) ? get_comment( $object_id ) : null;
			if ( $comment instanceof \WP_Comment ) {
				$excerpt = function_exists( 'wp_trim_words' )
					? wp_trim_words( (string) $comment->comment_content, 12, '…' )
					: (string) $comment->comment_content;

				return sprintf(
					/* translators: 1: review excerpt, 2: review id */
					__( 'Review #%2$d: %1$s', 'woo-ai-copilot' ),
					$excerpt,
					$object_id
				);
			}
		}

		return sprintf(
			/* translators: 1: object type, 2: object id */
			__( '%1$s #%2$d', 'woo-ai-copilot' ),
			ucfirst( $object_type ),
			$object_id
		);
	}

	/**
	 * Decode a JSON column into a plain value.
	 */
	protected function decodeJson( mixed $raw ): mixed {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return JSON_ERROR_NONE === json_last_error() ? $decoded : null;
	}
}
