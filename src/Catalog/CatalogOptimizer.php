<?php
/**
 * Catalog optimizer: generates AI proposals and queues (or auto-applies) them.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Catalog;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\AI\PromptTemplates;
use WooAICopilot\Catalog\Seo\SeoAdapter;
use WooAICopilot\Core\Async;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\PrivacyScrubber;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\QueueManager;
use WP_Error;

final class CatalogOptimizer {
	/**
	 * Fields Auto-Pilot may apply without manual review.
	 */
	public const AUTO_APPLY_FIELDS = array(
		'post_title',
		'post_excerpt',
		'post_content',
		'seo_title',
		'meta_description',
		'alt_text',
		'faq',
	);

	private AIService $ai;

	private PromptTemplates $templates;

	private QueueManager $queue;

	private Settings $settings;

	private SeoAdapter $seo;

	private JobRepository $jobs;

	private RedactingLogger $logger;

	public function __construct(
		AIService $ai,
		PromptTemplates $templates,
		QueueManager $queue,
		Settings $settings,
		SeoAdapter $seo,
		JobRepository $jobs,
		RedactingLogger $logger
	) {
		$this->ai        = $ai;
		$this->templates = $templates;
		$this->queue     = $queue;
		$this->settings  = $settings;
		$this->seo       = $seo;
		$this->jobs      = $jobs;
		$this->logger    = $logger;
	}

	/**
	 * Generate and queue optimization proposals for one product.
	 *
	 * @param array<string, mixed> $options userId, origin, mode, batchId, autoApply.
	 * @return array{product_id: int, queued: array<int, array<string, mixed>>, applied: array<int, array<string, mixed>>, skipped: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}|WP_Error
	 */
	public function optimizeProduct( int $product_id, array $options = array() ): array|WP_Error {
		$context = $this->buildProductContext( $product_id );
		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$voice      = $this->settings->brandVoiceText();
		$user_id    = (int) ( $options['userId'] ?? ( function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0 ) );
		$origin     = sanitize_key( (string) ( $options['origin'] ?? 'manual' ) );
		$mode       = 'auto_apply' === ( $options['mode'] ?? 'queue' ) ? 'auto_apply' : 'queue';
		$auto       = $mode === 'auto_apply' && ! empty( $options['autoApply'] );
		$batch_id   = isset( $options['batchId'] ) ? (string) $options['batchId'] : null;

		$outcome = array(
			'product_id' => $product_id,
			'queued'     => array(),
			'applied'    => array(),
			'skipped'    => array(),
			'errors'     => array(),
		);

		$requests = array(
			array(
				'kind'     => 'seo',
				'action'   => 'catalog_seo',
				'request'  => $this->templates->productSeo( $context, $voice ),
				'fields'   => array(
					'seo_title'        => 'seo_title',
					'meta_description' => 'meta_description',
				),
			),
			array(
				'kind'    => 'description',
				'action'  => 'catalog_description',
				'request' => $this->templates->productDescription( $context, $voice ),
				'fields'  => array(
					'short_description' => 'post_excerpt',
					'description'       => 'post_content',
					'faq'               => 'faq',
				),
			),
		);

		if ( ! empty( $context['image']['attachment_id'] ) ) {
			$requests[] = array(
				'kind'    => 'alt',
				'action'  => 'catalog_alt_text',
				'request' => $this->templates->altText( $context, $voice ),
				'fields'  => array( 'alt_text' => 'alt_text' ),
			);
		}

		foreach ( $requests as $bucket ) {
			$result = $this->ai->complete(
				$bucket['request'],
				$bucket['action'],
				array(
					'product_id' => $product_id,
					'origin'     => $origin,
				)
			);

			if ( is_wp_error( $result ) ) {
				$outcome['errors'][] = array(
					'field'   => $bucket['kind'],
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				);
				continue;
			}

			$data = $result['data'];

			foreach ( $bucket['fields'] as $response_key => $field_name ) {
				if ( ! array_key_exists( $response_key, $data ) ) {
					continue;
				}

				$this->handleField(
					$product_id,
					$field_name,
					$data[ $response_key ],
					array(
						'userId'  => $user_id,
						'origin'  => $origin,
						'mode'    => $mode,
						'auto'    => $auto,
						'batchId' => $batch_id,
					),
					$outcome
				);
			}
		}

		if ( array() === $outcome['queued'] && array() === $outcome['applied'] && array() !== $outcome['errors'] ) {
			$first = $outcome['errors'][0];
			return new WP_Error( (string) $first['code'], (string) $first['message'] );
		}

		return $outcome;
	}

	/**
	 * Queue a batch optimization job.
	 *
	 * @param array<int, int>      $product_ids Product ids.
	 * @param array<string, mixed> $options     origin, mode, batchSize.
	 * @return array<string, mixed>|WP_Error Job row.
	 */
	public function startBatch( array $product_ids, array $options = array() ): array|WP_Error {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $product_ids ) ) ) );

		if ( array() === $ids ) {
			return new WP_Error( 'wac_no_products', __( 'Select at least one product to optimize.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		if ( count( $ids ) > 500 ) {
			return new WP_Error( 'wac_batch_too_large', __( 'Optimize at most 500 products per batch.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		$mode        = 'auto_apply' === ( $options['mode'] ?? 'queue' ) ? 'auto_apply' : 'queue';
		$batch_size  = max( 5, min( 10, (int) ( $options['batchSize'] ?? 5 ) ) );
		$origin      = sanitize_key( (string) ( $options['origin'] ?? 'manual' ) );
		$user_id     = (int) ( $options['userId'] ?? ( function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0 ) );

		$job = $this->jobs->create(
			'catalog_optimize',
			array(
				'product_ids' => $ids,
				'batch_size'  => $batch_size,
				'mode'        => $mode,
				'origin'      => $origin,
			),
			$user_id,
			count( $ids )
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$enqueued = Async::enqueue( 'wac_catalog_optimize_batch', array( (int) $job['id'] ) );
		if ( is_wp_error( $enqueued ) ) {
			$this->jobs->fail( (int) $job['id'], $enqueued->get_error_message() );
			return $enqueued;
		}

		return $this->jobs->find( (int) $job['id'] ) ?? $job;
	}

	/**
	 * Action Scheduler callback for one optimization batch.
	 */
	public function processBatch( int $job_id ): void {
		$job = $this->jobs->claim( $job_id );
		if ( null === $job || 'catalog_optimize' !== $job['job_type'] ) {
			return;
		}

		$args        = is_array( $job['args'] ) ? $job['args'] : array();
		$ids         = isset( $args['product_ids'] ) && is_array( $args['product_ids'] ) ? array_values( array_map( 'intval', $args['product_ids'] ) ) : array();
		$batch_size  = max( 1, min( 10, (int) ( $args['batch_size'] ?? 5 ) ) );
		$cursor      = (int) $job['cursor_value'];
		$slice       = array_slice( $ids, $cursor, $batch_size );
		$mode        = 'auto_apply' === ( $args['mode'] ?? 'queue' ) ? 'auto_apply' : 'queue';
		$origin      = sanitize_key( (string) ( $args['origin'] ?? 'catalog_batch' ) );
		$user_id     = (int) $job['created_by'];

		$processed = (int) $job['processed_items'];
		$failed    = (int) $job['failed_items'];
		$last_error = null;

		foreach ( $slice as $product_id ) {
			$result = $this->optimizeProduct(
				(int) $product_id,
				array(
					'userId'    => $user_id,
					'origin'    => $origin,
					'mode'      => $mode,
					'autoApply' => $mode === 'auto_apply',
					'batchId'   => (string) $job['batch_id'],
				)
			);

			if ( is_wp_error( $result ) ) {
				$failed++;
				$last_error = $result->get_error_message();
			} else {
				$processed++;
				if ( array() !== $result['errors'] ) {
					$last_error = (string) $result['errors'][0]['message'];
				}
			}
		}

		$next_cursor = $cursor + count( $slice );
		$progress    = array(
			'cursor_value'    => $next_cursor,
			'processed_items' => $processed,
			'failed_items'    => $failed,
			'last_error'      => $last_error,
		);

		if ( $next_cursor >= count( $ids ) ) {
			$this->jobs->complete( $job_id, $progress );
			do_action( 'wac_catalog_batch_completed', $job_id, $processed, $failed );
			return;
		}

		$this->jobs->releaseForNextBatch( $job_id, $progress );

		$next = Async::enqueue( 'wac_catalog_optimize_batch', array( $job_id ) );
		if ( is_wp_error( $next ) ) {
			$this->jobs->fail( $job_id, $next->get_error_message() );
			$this->logger->error( 'Catalog batch could not be re-enqueued.', array( 'job_id' => $job_id ) );
		}
	}

	/**
	 * Sanitized product context sent to the AI (after the scrubber runs again).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function buildProductContext( int $product_id ): array|WP_Error {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return new WP_Error( 'wac_woocommerce_missing', __( 'WooCommerce is not available.', 'woo-ai-copilot' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) || $product->get_id() <= 0 ) {
			return new WP_Error( 'wac_object_missing', __( 'The product no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$categories = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		$tags       = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'names' ) );

		$attributes = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! is_object( $attribute ) ) {
				continue;
			}

			$name = wc_attribute_label( $attribute->get_name() );
			if ( $attribute->is_taxonomy() ) {
				$values = wc_get_product_terms( $product_id, $attribute->get_name(), array( 'fields' => 'names' ) );
				$values = is_array( $values ) ? array_values( array_map( 'strval', $values ) ) : array();
			} else {
				$options = $attribute->get_options();
				$values  = is_array( $options ) ? array_values( array_map( 'strval', $options ) ) : array();
			}

			$attributes[ (string) $name ] = array_slice( $values, 0, 20 );
		}

		$image_id  = (int) $product->get_image_id();
		$image     = array(
			'attachment_id' => $image_id,
			'alt'           => $image_id > 0 ? (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) : '',
			'filename'      => $image_id > 0 ? basename( (string) get_post_meta( $image_id, '_wp_attached_file', true ) ) : '',
			'title'         => $image_id > 0 ? (string) get_the_title( $image_id ) : '',
		);

		return array(
			'name'              => (string) $product->get_name(),
			'sku'               => (string) $product->get_sku(),
			'type'              => (string) $product->get_type(),
			'price'             => wp_strip_all_tags( (string) $product->get_price() ),
			'categories'        => is_array( $categories ) ? array_values( array_map( 'strval', $categories ) ) : array(),
			'tags'              => is_array( $tags ) ? array_values( array_map( 'strval', $tags ) ) : array(),
			'attributes'        => $attributes,
			'short_description' => PrivacyScrubber::limit( trim( wp_strip_all_tags( (string) $product->get_short_description() ) ), 600 ),
			'description'       => PrivacyScrubber::limit( trim( wp_strip_all_tags( (string) $product->get_description() ) ), 1500 ),
			'existing_seo_title'        => $this->seo->getTitle( $product_id ),
			'existing_meta_description' => $this->seo->getDescription( $product_id ),
			'image'             => $image,
		);
	}

	/**
	 * @param array<string, mixed> $options userId, origin, mode, auto, batchId.
	 * @param array<string, mixed> $outcome Outcome accumulator.
	 */
	private function handleField( int $product_id, string $field, mixed $value, array $options, array &$outcome ): void {
		$user_id = (int) $options['userId'];

		$item = $this->queue->propose(
			'catalog',
			'product',
			$product_id,
			$field,
			$value,
			array(
				'origin'     => (string) $options['origin'],
				'mode'       => (string) $options['mode'],
				'created_by' => $user_id,
				'batch_id'   => $options['batchId'],
			)
		);

		if ( is_wp_error( $item ) ) {
			if ( 'wac_no_change' === $item->get_error_code() ) {
				$outcome['skipped'][] = array(
					'field'   => $field,
					'reason'  => 'no_change',
				);
				return;
			}

			$outcome['errors'][] = array(
				'field'   => $field,
				'code'    => $item->get_error_code(),
				'message' => $item->get_error_message(),
			);
			return;
		}

		$auto_apply = ! empty( $options['auto'] ) && in_array( $field, self::AUTO_APPLY_FIELDS, true );

		if ( ! $auto_apply ) {
			$outcome['queued'][] = array(
				'queue_id' => (int) $item['id'],
				'field'    => $field,
				'after'    => json_decode( (string) $item['after_json'], true ),
			);
			return;
		}

		$approved = $this->queue->approve( (int) $item['id'], $user_id );

		if ( is_wp_error( $approved ) ) {
			$outcome['errors'][] = array(
				'field'   => $field,
				'code'    => $approved->get_error_code(),
				'message' => $approved->get_error_message(),
			);
			return;
		}

		$outcome['applied'][] = array(
			'queue_id'    => (int) $approved['queue_id'],
			'field'       => $field,
			'value'       => $approved['applied'],
			'snapshot_id' => (int) $approved['snapshot_id'],
		);
	}
}
