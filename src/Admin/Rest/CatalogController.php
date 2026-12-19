<?php
/**
 * Catalog audit and batch optimization REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Catalog\CatalogOptimizer;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class CatalogController extends BaseController {
	private CatalogScanner $scanner;

	private CatalogOptimizer $optimizer;

	public function __construct( Settings $settings, CatalogScanner $scanner, CatalogOptimizer $optimizer ) {
		parent::__construct( $settings );
		$this->scanner   = $scanner;
		$this->optimizer = $optimizer;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/catalog/audit',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'getAudit' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/catalog/scan',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'startScan' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/catalog/batch-optimize',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'batchOptimize' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'product_ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
					'mode'        => array(
						'type'              => 'string',
						'default'           => 'queue',
						'sanitize_callback' => 'sanitize_key',
					),
					'batch_size'  => array(
						'type'              => 'integer',
						'default'           => 5,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getAudit(): array {
		return $this->scanner->getSummary();
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function startScan( WP_REST_Request $request ): array|WP_Error {
		$job = $this->scanner->startScan( get_current_user_id() );

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		return array(
			'job'     => $job,
			'summary' => $this->scanner->getSummary(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function batchOptimize( WP_REST_Request $request ): array|WP_Error {
		$ids  = $this->intList( $request->get_param( 'product_ids' ), 500 );
		$mode = 'auto_apply' === $request->get_param( 'mode' ) ? 'auto_apply' : 'queue';

		$job = $this->optimizer->startBatch(
			$ids,
			array(
				'userId'    => get_current_user_id(),
				'origin'    => 'admin_batch',
				'mode'      => $mode,
				'batchSize' => max( 5, min( 10, (int) $request->get_param( 'batch_size' ) ) ),
			)
		);

		if ( is_wp_error( $job ) ) {
			return $job;
		}

		return array( 'job' => $job );
	}
}
