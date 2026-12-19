<?php
/**
 * Review digests and reply drafts. Replies are always queued for review.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Reviews;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\AI\PromptTemplates;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\QueueManager;
use WP_Error;

final class ReviewAnalyzer {
	private ReviewRepository $repository;

	private AIService $ai;

	private PromptTemplates $templates;

	private QueueManager $queue;

	private Settings $settings;

	private RedactingLogger $logger;

	public function __construct(
		ReviewRepository $repository,
		AIService $ai,
		PromptTemplates $templates,
		QueueManager $queue,
		Settings $settings,
		RedactingLogger $logger
	) {
		$this->repository = $repository;
		$this->ai         = $ai;
		$this->templates  = $templates;
		$this->queue      = $queue;
		$this->settings   = $settings;
		$this->logger     = $logger;
	}

	/**
	 * Generate (or reuse) a product review digest.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function generateDigest( int $product_id, bool $force = false ): array|WP_Error {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'wac_woocommerce_missing', __( 'WooCommerce is not available.', 'woo-ai-copilot' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) || $product->get_id() <= 0 ) {
			return new WP_Error( 'wac_object_missing', __( 'The product does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$existing = $this->repository->getDigest( $product_id );

		if ( ! $force && is_array( $existing ) && ! empty( $existing['generated_at'] ) ) {
			$generated = strtotime( (string) $existing['generated_at'] );
			if ( false !== $generated && ( time() - $generated ) < ( 30 * DAY_IN_SECONDS ) ) {
				return $existing;
			}
		}

		$reviews = $this->repository->forProduct( $product_id, 20 );
		$minimum = max( 1, (int) apply_filters( 'wac_review_summary_min_reviews', 2 ) );

		if ( count( $reviews ) < $minimum ) {
			return new WP_Error(
				'wac_not_enough_reviews',
				sprintf(
					/* translators: %d: minimum number of reviews */
					__( 'At least %d approved reviews are needed to generate a summary.', 'woo-ai-copilot' ),
					$minimum
				),
				array( 'status' => 400 )
			);
		}

		$product_context = array(
			'name'        => (string) $product->get_name(),
			'categories'  => array_values( array_map( 'strval', (array) wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) ) ) ),
			'description' => mb_substr( wp_strip_all_tags( (string) $product->get_description() ), 0, 500 ),
		);

		$response = $this->ai->complete(
			$this->templates->reviewDigest( $reviews, $this->settings->brandVoiceText() ),
			'review_digest',
			array( 'product_id' => $product_id )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$digest = array(
			'data'         => $response['data'],
			'generated_at' => gmdate( 'c' ),
			'review_count' => count( $reviews ),
			'product'      => $product_context,
			'usage'        => $response['usage'],
			'provider'     => $response['provider'],
			'model'        => $response['model'],
		);

		$this->repository->saveDigest( $product_id, $digest );

		do_action( 'wac_review_summary_generated', $product_id, $digest );

		return $digest;
	}

	/**
	 * Draft a reply and queue it. Never posts directly.
	 *
	 * @return array{reply: string, queue_item: array<string, mixed>, usage: array<string, mixed>}|WP_Error
	 */
	public function draftReply( int $review_id, int $user_id = 0 ): array|WP_Error {
		$review = $this->repository->find( $review_id );

		if ( null === $review ) {
			return new WP_Error( 'wac_review_missing', __( 'That review no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$product_context = array(
			'name' => (string) $review['product_name'],
		);

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $review['product_id'] );
			if ( is_object( $product ) ) {
				$product_context['description'] = mb_substr( wp_strip_all_tags( (string) $product->get_description() ), 0, 500 );
			}
		}

		$response = $this->ai->complete(
			$this->templates->reviewReply( $review, $product_context, $this->settings->brandVoiceText() ),
			'review_reply',
			array( 'review_id' => $review_id )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$reply = (string) ( $response['data']['reply'] ?? '' );

		$item = $this->queue->propose(
			'reviews',
			'review',
			$review_id,
			'reply',
			$reply,
			array(
				'origin'     => 'review_reply',
				'mode'       => 'queue',
				'created_by' => $user_id,
			)
		);

		if ( is_wp_error( $item ) ) {
			return $item;
		}

		return array(
			'reply'      => $reply,
			'queue_item' => $item,
			'usage'      => $response['usage'],
		);
	}
}
