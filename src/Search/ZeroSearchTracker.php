<?php
/**
 * Records WooCommerce searches that returned no products.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Search;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ZeroSearchTracker {
	private ZeroSearchRepository $repository;

	public function __construct( ZeroSearchRepository $repository ) {
		$this->repository = $repository;
	}

	public function trackNoResults(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! function_exists( 'is_search' ) || ! is_search() ) {
			return;
		}

		$term = function_exists( 'get_search_query' ) ? (string) get_search_query( false ) : '';

		if ( '' === trim( $term ) ) {
			return;
		}

		$this->repository->record( $term );
	}
}
