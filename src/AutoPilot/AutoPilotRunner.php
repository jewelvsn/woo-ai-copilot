<?php
/**
 * Auto-Pilot task runner. All apply operations go through the queue pipeline.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AutoPilot;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Analytics\DailyBriefing;
use WooAICopilot\Catalog\CatalogOptimizer;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Queue\QueueManager;
use WooAICopilot\Reviews\ReviewAnalyzer;
use WooAICopilot\Reviews\ReviewRepository;
use WooAICopilot\Search\ZeroSearchAnalyzer;
use WP_Error;

final class AutoPilotRunner {
	private Guardrails $guardrails;

	private CatalogOptimizer $optimizer;

	private CatalogScanner $scanner;

	private DailyBriefing $briefing;

	private ZeroSearchAnalyzer $searches;

	private ReviewRepository $reviews;

	private ReviewAnalyzer $review_analyzer;

	private QueueManager $queue;

	private RedactingLogger $logger;

	public function __construct(
		Guardrails $guardrails,
		CatalogOptimizer $optimizer,
		CatalogScanner $scanner,
		DailyBriefing $briefing,
		ZeroSearchAnalyzer $searches,
		ReviewRepository $reviews,
		ReviewAnalyzer $review_analyzer,
		QueueManager $queue,
		RedactingLogger $logger
	) {
		$this->guardrails     = $guardrails;
		$this->optimizer      = $optimizer;
		$this->scanner        = $scanner;
		$this->briefing       = $briefing;
		$this->searches       = $searches;
		$this->reviews        = $reviews;
		$this->review_analyzer = $review_analyzer;
		$this->queue          = $queue;
		$this->logger         = $logger;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function processProduct( int $product_id, string $task = 'new_products' ): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( $task ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'That Auto-Pilot task is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		if ( $this->guardrails->isProductExcluded( $product_id ) ) {
			return new WP_Error( 'wac_product_excluded', __( 'That product is excluded from Auto-Pilot.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		if ( $this->recentlyOptimized( $product_id ) ) {
			return new WP_Error( 'wac_recently_optimized', __( 'That product was optimized recently, so Auto-Pilot skipped it.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$mode   = $this->guardrails->modeFor( $task );
		$result = $this->optimizer->optimizeProduct(
			$product_id,
			array(
				'userId'    => 0,
				'origin'    => 'autopilot',
				'mode'      => $mode,
				'autoApply' => 'auto_apply' === $mode,
			)
		);

		if ( is_wp_error( $result ) ) {
			$this->guardrails->recordRun( $task, array( 'product_id' => $product_id, 'error' => $result->get_error_message() ) );
			return $result;
		}

		update_post_meta( $product_id, '_wac_last_optimized_at', gmdate( 'c' ) );
		$this->guardrails->recordRun( $task, array( 'product_id' => $product_id, 'queued' => count( $result['queued'] ), 'applied' => count( $result['applied'] ) ) );

		return $result;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function runBackfill( int $limit = 5 ): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( 'catalog_backfill' ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'Catalog backfill is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$limit  = max( 1, min( 10, $limit ) );
		$ids    = $this->scanner->getSummary()['product_ids'];
		$mode   = $this->guardrails->modeFor( 'catalog_backfill' );
		$result = array(
			'processed' => 0,
			'queued'    => 0,
			'applied'   => 0,
			'errors'    => array(),
		);

		if ( array() === $ids ) {
			$ids = $this->fallbackCandidates( 50 );
		}

		foreach ( $ids as $product_id ) {
			if ( $result['processed'] >= $limit ) {
				break;
			}

			$product_id = (int) $product_id;

			if ( $product_id <= 0 || $this->guardrails->isProductExcluded( $product_id ) || $this->recentlyOptimized( $product_id ) ) {
				continue;
			}

			$optimized = $this->optimizer->optimizeProduct(
				$product_id,
				array(
					'userId'    => 0,
					'origin'    => 'autopilot_backfill',
					'mode'      => $mode,
					'autoApply' => 'auto_apply' === $mode,
				)
			);

			$result['processed']++;

			if ( is_wp_error( $optimized ) ) {
				$result['errors'][] = array( 'product_id' => $product_id, 'message' => $optimized->get_error_message() );
				continue;
			}

			$result['queued']  += count( $optimized['queued'] );
			$result['applied'] += count( $optimized['applied'] );

			if ( array() !== $optimized['errors'] ) {
				$result['errors'][] = array( 'product_id' => $product_id, 'message' => (string) $optimized['errors'][0]['message'] );
			}

			update_post_meta( $product_id, '_wac_last_optimized_at', gmdate( 'c' ) );
		}

		$this->guardrails->recordRun( 'catalog_backfill', $result );

		return $result;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function runBriefing(): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( 'daily_briefing' ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'Daily briefing is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$briefing = $this->briefing->get( true );
		$this->guardrails->recordRun( 'daily_briefing', array( 'ai' => null !== $briefing['ai'], 'error' => $briefing['ai_error']['code'] ?? null ) );

		return $briefing;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function runZeroSearchDigest(): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( 'zero_search_digest' ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'Zero-result search digest is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$result = $this->searches->digest( 5 );
		$this->guardrails->recordRun( 'zero_search_digest', $result );

		return $result;
	}

	/**
	 * Draft replies for recent pending reviews (always queued).
	 *
	 * @return array{processed: int, drafted: int, errors: array<int, array<string, mixed>>}|WP_Error
	 */
	public function runReviews( int $limit = 5 ): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( 'reviews' ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'Review drafting is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$result = array(
			'processed' => 0,
			'drafted'   => 0,
			'errors'    => array(),
		);

		foreach ( $this->reviews->pending( max( 1, min( 10, $limit ) ) ) as $review ) {
			$result['processed']++;
			$review_id = (int) $review['id'];

			if ( $this->queue->hasItemFor( 'review', $review_id, 'reply', array( 'pending', 'processing', 'applied' ) ) ) {
				continue;
			}

			$draft = $this->review_analyzer->draftReply( $review_id, 0 );

			if ( is_wp_error( $draft ) ) {
				$result['errors'][] = array( 'review_id' => $review_id, 'message' => $draft->get_error_message() );
				continue;
			}

			$result['drafted']++;
		}

		$this->guardrails->recordRun( 'reviews', $result );

		return $result;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function processReview( int $review_id ): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		if ( ! $this->guardrails->taskEnabled( 'reviews' ) ) {
			return new WP_Error( 'wac_task_disabled', __( 'Review drafting is disabled.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		if ( $this->queue->hasItemFor( 'review', $review_id, 'reply', array( 'pending', 'processing', 'applied' ) ) ) {
			return new WP_Error( 'wac_reply_exists', __( 'A reply draft already exists for that review.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$draft = $this->review_analyzer->draftReply( $review_id, 0 );

		if ( is_wp_error( $draft ) ) {
			return $draft;
		}

		$this->guardrails->recordRun( 'reviews', array( 'review_id' => $review_id, 'drafted' => 1 ) );

		return $draft;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function runWeeklyAudit(): array|WP_Error {
		$can = $this->guardrails->canRun();
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		$job = $this->scanner->startScan( 0 );

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$result = array( 'job_id' => (int) $job['id'], 'status' => (string) $job['status'] );
		$this->guardrails->recordRun( 'weekly_audit', $result );

		return $result;
	}

	/**
	 * @return array<int, int>
	 */
	private function fallbackCandidates( int $max ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$ids = wc_get_products(
			array(
				'limit'   => max( 1, $max ),
				'return'  => 'ids',
				'status'  => 'publish',
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		$candidates = array();
		foreach ( $ids as $id ) {
			if ( array() !== $this->scanner->analyzeProduct( (int) $id ) ) {
				$candidates[] = (int) $id;
			}
		}

		return $candidates;
	}

	private function recentlyOptimized( int $product_id ): bool {
		$last = get_post_meta( $product_id, '_wac_last_optimized_at', true );

		if ( ! is_string( $last ) || '' === $last ) {
			return false;
		}

		$timestamp = strtotime( $last );

		return false !== $timestamp && ( time() - $timestamp ) < ( 30 * DAY_IN_SECONDS );
	}
}
