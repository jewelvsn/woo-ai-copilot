<?php
/**
 * Zero-result search REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WooAICopilot\Search\ZeroSearchAnalyzer;
use WooAICopilot\Search\ZeroSearchRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class SearchController extends BaseController {
	private ZeroSearchRepository $repository;

	private ZeroSearchAnalyzer $analyzer;

	public function __construct( Settings $settings, ZeroSearchRepository $repository, ZeroSearchAnalyzer $analyzer ) {
		parent::__construct( $settings );
		$this->repository = $repository;
		$this->analyzer   = $analyzer;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/searches/zero-results',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'listSearches' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'limit'       => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'unresolved'  => array(
						'type'              => 'boolean',
						'default'           => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/searches/suggest-fix',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'suggestFix' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id'    => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'force' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/searches/queue-tags',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'queueTags' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'search_id'   => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'product_id'  => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'terms'       => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/searches/ignore',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ignore' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function listSearches( WP_REST_Request $request ): array {
		$limit = max( 1, min( 100, (int) $request->get_param( 'limit' ) ) );
		$rows  = $this->repository->top( $limit, (bool) $request->get_param( 'unresolved' ) );

		foreach ( $rows as &$row ) {
			$row['id']        = (int) $row['id'];
			$row['hit_count'] = (int) $row['hit_count'];
		}
		unset( $row );

		return $rows;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function suggestFix( WP_REST_Request $request ): array|WP_Error {
		$result = $this->analyzer->analyze(
			(int) $request->get_param( 'id' ),
			array( 'force' => (bool) $request->get_param( 'force' ) )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'search' => $result );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function queueTags( WP_REST_Request $request ): array|WP_Error {
		$terms = $this->stringList( $request->get_param( 'terms' ), 10 );

		if ( array() === $terms ) {
			return new WP_Error( 'wac_no_terms', __( 'Provide at least one tag name.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		$result = $this->analyzer->queueTagProposal(
			(int) $request->get_param( 'search_id' ),
			(int) $request->get_param( 'product_id' ),
			$terms,
			get_current_user_id()
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'queue_item' => $result );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function ignore( WP_REST_Request $request ): array|WP_Error {
		$ok = $this->analyzer->markIgnored( (int) $request->get_param( 'id' ) );

		if ( ! $ok ) {
			return new WP_Error( 'wac_ignore_failed', __( 'That search could not be marked as ignored.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		return array( 'ignored' => true );
	}
}
