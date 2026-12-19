<?php
/**
 * Catalog audit scanner. Finds products missing SEO, copy, alt text, or FAQ.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Catalog;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Catalog\Seo\SeoAdapter;
use WooAICopilot\Core\Async;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\RedactingLogger;
use WP_Error;

final class CatalogScanner {
	public const OPTION = 'wac_catalog_scan';

	public const ISSUES = array( 'seo_title', 'meta_description', 'description', 'short_description', 'alt_text', 'faq', 'no_image' );

	private JobRepository $jobs;

	private SeoAdapter $seo;

	private RedactingLogger $logger;

	public function __construct( JobRepository $jobs, SeoAdapter $seo, RedactingLogger $logger ) {
		$this->jobs   = $jobs;
		$this->seo    = $seo;
		$this->logger = $logger;
	}

	/**
	 * Start an async catalog scan.
	 *
	 * @return array<string, mixed>|WP_Error Job row.
	 */
	public function startScan( int $user_id = 0 ): array|WP_Error {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return new WP_Error( 'wac_woocommerce_missing', __( 'WooCommerce is not available.', 'woo-ai-copilot' ) );
		}

		$total = $this->countProducts();
		$job   = $this->jobs->create(
			'catalog_scan',
			array( 'batch_size' => 20 ),
			$user_id,
			$total
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		$this->resetSummary( $total );

		$enqueued = Async::enqueue( 'wac_catalog_scan_batch', array( (int) $job['id'] ) );
		if ( is_wp_error( $enqueued ) ) {
			$this->jobs->fail( (int) $job['id'], $enqueued->get_error_message() );
			return $enqueued;
		}

		return $this->jobs->find( (int) $job['id'] ) ?? $job;
	}

	/**
	 * Action Scheduler callback for one scan batch.
	 */
	public function processBatch( int $job_id ): void {
		$job = $this->jobs->claim( $job_id );
		if ( null === $job || 'catalog_scan' !== $job['job_type'] ) {
			return;
		}

		$batch_size = max( 1, min( 50, (int) ( $job['args']['batch_size'] ?? 20 ) ) );
		$page       = (int) $job['cursor_value'];

		$result = wc_get_products(
			array(
				'limit'    => $batch_size,
				'page'     => $page + 1,
				'paginate' => true,
				'return'   => 'objects',
				'orderby'  => 'ID',
				'order'    => 'ASC',
				'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			)
		);

		$products = is_object( $result ) && isset( $result->products ) ? $result->products : array();
		$total    = is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;

		$summary  = $this->getSummary();
		$scanned  = 0;

		foreach ( $products as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				continue;
			}

			$product_id = (int) $product->get_id();
			$issues     = $this->analyzeProduct( $product_id );

			foreach ( $issues as $issue ) {
				if ( isset( $summary['issues'][ $issue ] ) ) {
					$summary['issues'][ $issue ]++;
				}
			}

			if ( array() !== $issues && count( $summary['product_ids'] ) < 1000 && ! in_array( $product_id, $summary['product_ids'], true ) ) {
				$summary['product_ids'][] = $product_id;
			}

			$scanned++;
		}

		$summary['scanned']    = (int) $summary['scanned'] + $scanned;
		$summary['total']      = max( $total, (int) $summary['total'] );
		$summary['updated_at'] = gmdate( 'c' );

		$processed  = (int) $job['processed_items'] + $scanned;
		$next_cursor = $page + 1;
		$done       = count( $products ) < $batch_size || ( $total > 0 && ( $next_cursor * $batch_size ) >= $total );

		if ( $done ) {
			$summary['complete'] = true;
			update_option( self::OPTION, $summary, false );

			$this->jobs->complete(
				$job_id,
				array(
					'cursor_value'    => $next_cursor,
					'processed_items' => $processed,
					'total_items'     => (int) $summary['total'],
				)
			);

			do_action( 'wac_catalog_scan_completed', $summary );

			return;
		}

		update_option( self::OPTION, $summary, false );

		$this->jobs->releaseForNextBatch(
			$job_id,
			array(
				'cursor_value'    => $next_cursor,
				'processed_items' => $processed,
				'total_items'     => (int) $summary['total'],
			)
		);

		$next = Async::enqueue( 'wac_catalog_scan_batch', array( $job_id ) );
		if ( is_wp_error( $next ) ) {
			$this->jobs->fail( $job_id, $next->get_error_message() );
			$this->logger->error( 'Catalog scan batch could not be re-enqueued.', array( 'job_id' => $job_id ) );
		}
	}

	/**
	 * @return array<int, string> Issue keys for a product.
	 */
	public function analyzeProduct( int $product_id ): array {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! is_object( $product ) || $product->get_id() <= 0 ) {
			return array();
		}

		$issues = array();

		if ( '' === trim( $this->seo->getTitle( $product_id ) ) ) {
			$issues[] = 'seo_title';
		}

		if ( '' === trim( $this->seo->getDescription( $product_id ) ) ) {
			$issues[] = 'meta_description';
		}

		$description = trim( wp_strip_all_tags( (string) $product->get_description() ) );
		if ( $this->length( $description ) < 60 ) {
			$issues[] = 'description';
		}

		$short = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
		if ( $this->length( $short ) < 20 ) {
			$issues[] = 'short_description';
		}

		$image_id = (int) $product->get_image_id();
		if ( $image_id <= 0 ) {
			$issues[] = 'no_image';
		} elseif ( '' === trim( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) ) {
			$issues[] = 'alt_text';
		}

		$faq = get_post_meta( $product_id, '_wac_faq', true );
		if ( ! is_string( $faq ) || '' === trim( $faq ) || '[]' === $faq ) {
			$issues[] = 'faq';
		}

		return $issues;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getSummary(): array {
		$defaults = array(
			'scanned'     => 0,
			'total'       => 0,
			'issues'      => array_fill_keys( self::ISSUES, 0 ),
			'product_ids' => array(),
			'complete'    => false,
			'started_at'  => '',
			'updated_at'  => '',
		);

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$summary          = array_merge( $defaults, $stored );
		$summary['issues'] = array_merge( $defaults['issues'], is_array( $stored['issues'] ?? null ) ? $stored['issues'] : array() );
		$summary['product_ids'] = is_array( $summary['product_ids'] ) ? array_values( array_map( 'intval', $summary['product_ids'] ) ) : array();

		return $summary;
	}

	private function resetSummary( int $total ): void {
		update_option(
			self::OPTION,
			array(
				'scanned'     => 0,
				'total'       => $total,
				'issues'      => array_fill_keys( self::ISSUES, 0 ),
				'product_ids' => array(),
				'complete'    => false,
				'started_at'  => gmdate( 'c' ),
				'updated_at'  => gmdate( 'c' ),
			),
			false
		);
	}

	private function countProducts(): int {
		$result = wc_get_products(
			array(
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
				'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			)
		);

		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	private function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}
}
