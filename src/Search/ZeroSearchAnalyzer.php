<?php
/**
 * AI suggestions for zero-result searches.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Search;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\AI\PromptTemplates;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\QueueManager;
use WP_Error;

final class ZeroSearchAnalyzer {
	private AIService $ai;

	private PromptTemplates $templates;

	private ZeroSearchRepository $repository;

	private QueueManager $queue;

	private Settings $settings;

	private RedactingLogger $logger;

	public function __construct(
		AIService $ai,
		PromptTemplates $templates,
		ZeroSearchRepository $repository,
		QueueManager $queue,
		Settings $settings,
		RedactingLogger $logger
	) {
		$this->ai         = $ai;
		$this->templates  = $templates;
		$this->repository = $repository;
		$this->queue      = $queue;
		$this->settings   = $settings;
		$this->logger     = $logger;
	}

	/**
	 * @param array<string, mixed> $options force.
	 * @return array<string, mixed>|WP_Error Updated row with suggestion.
	 */
	public function analyze( int $id, array $options = array() ): array|WP_Error {
		$row = $this->repository->find( $id );

		if ( null === $row ) {
			return new WP_Error( 'wac_search_missing', __( 'That zero-result search no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$force = ! empty( $options['force'] );

		if ( ! $force && is_array( $row['suggestion'] ) && ! empty( $row['suggestion']['generated_at'] ) ) {
			return $row;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => array( 'product_cat', 'product_tag' ),
				'hide_empty' => false,
				'number'     => 100,
				'fields'     => 'names',
			)
		);

		$terms = is_array( $terms ) ? array_values( array_map( 'strval', $terms ) ) : array();

		$response = $this->ai->complete(
			$this->templates->zeroSearchFix( (string) $row['query_term'], $terms, $this->settings->brandVoiceText() ),
			'zero_search_fix',
			array( 'search_id' => $id )
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$suggestion = array_merge(
			$response['data'],
			array(
				'generated_at' => gmdate( 'c' ),
				'provider'     => $response['provider'],
				'model'        => $response['model'],
				'usage'        => $response['usage'],
			)
		);

		$this->repository->updateSuggestion( $id, $suggestion );

		do_action( 'wac_zero_search_suggestion_created', $id, $suggestion );

		$updated           = $this->repository->find( $id );
		$updated['usage']  = $response['usage'];

		return $updated ?? $row;
	}

	/**
	 * Analyze the top unresolved searches.
	 *
	 * @return array{analyzed: int, errors: array<int, array<string, mixed>>}
	 */
	public function digest( int $limit = 5 ): array {
		$rows   = $this->repository->top( max( 1, min( 20, $limit ) ), true );
		$result = array(
			'analyzed' => 0,
			'errors'   => array(),
		);

		foreach ( $rows as $row ) {
			$response = $this->analyze( (int) $row['id'] );

			if ( is_wp_error( $response ) ) {
				$result['errors'][] = array(
					'id'      => (int) $row['id'],
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				);
				continue;
			}

			$result['analyzed']++;
		}

		return $result;
	}

	/**
	 * Queue a tag proposal for a product. Taxonomy changes are always manual.
	 *
	 * @param array<int, string> $terms Tag names.
	 * @return array<string, mixed>|WP_Error Queue row.
	 */
	public function queueTagProposal( int $search_id, int $product_id, array $terms, int $user_id ): array|WP_Error {
		$row = $this->repository->find( $search_id );

		if ( null === $row ) {
			return new WP_Error( 'wac_search_missing', __( 'That zero-result search no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		if ( ! function_exists( 'wc_get_product' ) || ! wc_get_product( $product_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The selected product does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$terms = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $terms ) ) ) );

		if ( array() === $terms ) {
			return new WP_Error( 'wac_no_terms', __( 'Provide at least one tag name.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		return $this->queue->propose(
			'search',
			'product',
			$product_id,
			'product_tag',
			$terms,
			array(
				'origin'     => 'zero_search',
				'mode'       => 'queue',
				'created_by' => $user_id,
			)
		);
	}

	public function markIgnored( int $id ): bool {
		return $this->repository->markStatus( $id, 'ignored' );
	}
}
