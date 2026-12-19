<?php
/**
 * Reviews REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WooAICopilot\Reviews\ReviewAnalyzer;
use WooAICopilot\Reviews\ReviewRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class ReviewsController extends BaseController {
	private ReviewRepository $repository;

	private ReviewAnalyzer $analyzer;

	public function __construct( Settings $settings, ReviewRepository $repository, ReviewAnalyzer $analyzer ) {
		parent::__construct( $settings );
		$this->repository = $repository;
		$this->analyzer   = $analyzer;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/reviews/pending',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'pending' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/reviews/generate-summary',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generateSummary' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'product_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'force'      => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/reviews/draft-reply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'draftReply' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'review_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function pending( WP_REST_Request $request ): array {
		$page = $this->pagination( $request );

		return array(
			'items' => $this->repository->pending( $page['per_page'], $page['page'] ),
			'total' => $this->repository->pendingCount(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function generateSummary( WP_REST_Request $request ): array|WP_Error {
		$result = $this->analyzer->generateDigest(
			(int) $request->get_param( 'product_id' ),
			(bool) $request->get_param( 'force' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array( 'summary' => $result );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function draftReply( WP_REST_Request $request ): array|WP_Error {
		$result = $this->analyzer->draftReply(
			(int) $request->get_param( 'review_id' ),
			get_current_user_id()
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $result;
	}
}
