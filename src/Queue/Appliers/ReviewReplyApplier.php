<?php
/**
 * Review reply applier. Queue-only by policy.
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

final class ReviewReplyApplier implements FieldApplierInterface {
	public function getObjectType(): string {
		return 'review';
	}

	public function getFields(): array {
		return array( 'reply' );
	}

	public function exists( int $object_id ): bool {
		$comment = get_comment( $object_id );
		return $comment instanceof \WP_Comment && in_array( (string) $comment->comment_type, array( 'review', 'comment', '' ), true );
	}

	/**
	 * @return array{reply_ids: array<int, int>}|WP_Error
	 */
	public function read( int $object_id, string $field ): mixed {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The review no longer exists.', 'woo-ai-copilot' ) );
		}

		$ids = get_comments(
			array(
				'parent' => $object_id,
				'status' => 'approve,hold',
				'fields' => 'ids',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		$ids = array_values( array_map( 'intval', (array) $ids ) );

		return array( 'reply_ids' => $ids );
	}

	public function validate( int $object_id, string $field, mixed $value ): true|WP_Error {
		if ( ! $this->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The review does not exist.', 'woo-ai-copilot' ) );
		}

		if ( ! is_string( $value ) ) {
			return new WP_Error( 'wac_invalid_value', __( 'The reply must be text.', 'woo-ai-copilot' ) );
		}

		$text = trim( wp_strip_all_tags( $value ) );
		$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );

		if ( $len < 10 ) {
			return new WP_Error( 'wac_value_too_short', __( 'The reply is too short.', 'woo-ai-copilot' ) );
		}

		if ( $len > 1500 ) {
			return new WP_Error( 'wac_value_too_long', __( 'The reply exceeds 1500 characters.', 'woo-ai-copilot' ) );
		}

		return true;
	}

	public function write( int $object_id, string $field, mixed $value ): mixed {
		$valid = $this->validate( $object_id, $field, $value );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$review = get_comment( $object_id );
		if ( ! $review instanceof \WP_Comment ) {
			return new WP_Error( 'wac_object_missing', __( 'The review no longer exists.', 'woo-ai-copilot' ) );
		}

		$user      = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$author    = $user && $user->exists() ? (string) $user->display_name : __( 'Store owner', 'woo-ai-copilot' );
		$author_id = $user && $user->exists() ? (int) $user->ID : 0;
		$email     = $user && $user->exists() ? (string) $user->user_email : '';

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => (int) $review->comment_post_ID,
				'comment_parent'       => $object_id,
				'comment_content'      => sanitize_textarea_field( (string) $value ),
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_author_url'   => '',
				'comment_author_IP'    => '',
				'comment_agent'        => '',
				'comment_type'         => 'comment',
				'comment_approved'     => 1,
				'user_id'              => $author_id,
				'comment_date'         => current_time( 'mysql' ),
				'comment_date_gmt'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		if ( ! $comment_id ) {
			return new WP_Error( 'wac_reply_failed', __( 'The review reply could not be created.', 'woo-ai-copilot' ) );
		}

		return $this->read( $object_id, $field );
	}

	public function rollback( int $object_id, string $field, array $snapshot ): true|WP_Error {
		$previous = $snapshot['value'] ?? array();
		$previous = is_array( $previous ) && isset( $previous['reply_ids'] ) ? array_map( 'intval', (array) $previous['reply_ids'] ) : array();

		$current = $this->read( $object_id, $field );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$current_ids = isset( $current['reply_ids'] ) ? array_map( 'intval', (array) $current['reply_ids'] ) : array();

		foreach ( $current_ids as $reply_id ) {
			if ( ! in_array( $reply_id, $previous, true ) ) {
				wp_delete_comment( $reply_id, true );
			}
		}

		return true;
	}
}
