<?php
/**
 * Review repository.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Reviews;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReviewRepository {
	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function pending( int $limit = 20, int $page = 1 ): array {
		$comments = get_comments(
			array(
				'status'  => 'hold',
				'type'    => 'review',
				'number'  => max( 1, min( 100, $limit ) ),
				'offset'  => ( max( 1, $page ) - 1 ) * max( 1, min( 100, $limit ) ),
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		return array_map( array( $this, 'map' ), is_array( $comments ) ? $comments : array() );
	}

	/**
	 * Anonymized review payloads for AI calls (no author name or email).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function forProduct( int $product_id, int $limit = 20 ): array {
		$comments = get_comments(
			array(
				'post_id' => $product_id,
				'status'  => 'approve',
				'type'    => 'review',
				'number'  => max( 1, min( 50, $limit ) ),
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
			)
		);

		$reviews = array();
		foreach ( is_array( $comments ) ? $comments : array() as $comment ) {
			$mapped = $this->map( $comment );
			unset( $mapped['author'] );
			$reviews[] = $mapped;
		}

		return $reviews;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find( int $review_id ): ?array {
		$comment = get_comment( $review_id );

		if ( ! $comment instanceof \WP_Comment || 'review' !== (string) $comment->comment_type ) {
			return null;
		}

		return $this->map( $comment );
	}

	public function pendingCount(): int {
		return (int) get_comments(
			array(
				'status' => 'hold',
				'type'   => 'review',
				'count'  => true,
			)
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getDigest( int $product_id ): ?array {
		$raw = get_post_meta( $product_id, '_wac_review_digest', true );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * @param array<string, mixed> $digest Digest payload.
	 */
	public function saveDigest( int $product_id, array $digest ): void {
		update_post_meta( $product_id, '_wac_review_digest', (string) wp_json_encode( $digest ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function map( \WP_Comment $comment ): array {
		$rating = (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true );

		return array(
			'id'           => (int) $comment->comment_ID,
			'product_id'   => (int) $comment->comment_post_ID,
			'product_name' => (string) get_the_title( (int) $comment->comment_post_ID ),
			'rating'       => max( 0, min( 5, $rating ) ),
			'content'      => (string) $comment->comment_content,
			'author'       => (string) $comment->comment_author,
			'approved'     => (string) $comment->comment_approved,
			'created_at'   => mysql2date( 'c', (string) $comment->comment_date_gmt, false ),
		);
	}
}
