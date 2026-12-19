<?php
/**
 * Aggregate, anonymized store metrics. No customer records leave this class.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Analytics;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\CostGuard;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\Installer;

final class MetricsCollector {
	private CostGuard $cost_guard;

	private CatalogScanner $scanner;

	public function __construct( CostGuard $cost_guard, CatalogScanner $scanner ) {
		$this->cost_guard = $cost_guard;
		$this->scanner    = $scanner;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function collect(): array {
		$now          = time();
		$today_start  = gmdate( 'Y-m-d 00:00:00', $now );
		$today_end    = gmdate( 'Y-m-d H:i:s', $now );
		$yesterday_start = gmdate( 'Y-m-d 00:00:00', $now - DAY_IN_SECONDS );
		$yesterday_end   = gmdate( 'Y-m-d 23:59:59', $now - DAY_IN_SECONDS );
		$week_start      = gmdate( 'Y-m-d 00:00:00', $now - ( 6 * DAY_IN_SECONDS ) );
		$prev_week_start = gmdate( 'Y-m-d 00:00:00', $now - ( 13 * DAY_IN_SECONDS ) );
		$prev_week_end   = gmdate( 'Y-m-d 23:59:59', $now - ( 7 * DAY_IN_SECONDS ) );

		$today      = $this->summarizeOrders( $today_start, $today_end );
		$yesterday  = $this->summarizeOrders( $yesterday_start, $yesterday_end );
		$week       = $this->summarizeOrders( $week_start, $today_end );
		$prev_week  = $this->summarizeOrders( $prev_week_start, $prev_week_end );

		$catalog = $this->scanner->getSummary();

		return array(
			'generated_at'     => gmdate( 'c' ),
			'currency'         => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'today'            => $today,
			'yesterday'        => $yesterday,
			'last_7_days'      => $week,
			'previous_7_days'  => $prev_week,
			'changes'          => array(
				'today_revenue_pct' => $this->percentChange( $today['revenue'], $yesterday['revenue'] ),
				'today_orders_pct'  => $this->percentChange( (float) $today['orders'], (float) $yesterday['orders'] ),
				'week_revenue_pct'  => $this->percentChange( $week['revenue'], $prev_week['revenue'] ),
				'week_orders_pct'   => $this->percentChange( (float) $week['orders'], (float) $prev_week['orders'] ),
			),
			'catalog'          => array(
				'products'      => $this->countProducts(),
				'out_of_stock'  => $this->countOutOfStock(),
				'audit_issues'  => $catalog['issues'],
				'audit_scanned' => (int) $catalog['scanned'],
				'audit_complete'=> (bool) $catalog['complete'],
			),
			'approvals'        => array(
				'pending' => $this->countPendingApprovals(),
			),
			'search'           => array(
				'unresolved_zero_results' => $this->countUnresolvedSearches(),
			),
			'reviews'          => array(
				'pending' => $this->countPendingReviews(),
			),
			'ai_usage'         => $this->cost_guard->status(),
		);
	}

	/**
	 * @return array{orders: int, revenue: float}
	 */
	public function summarizeOrders( string $from_gmt, string $to_gmt ): array {
		if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_is_paid_statuses' ) ) {
			return array( 'orders' => 0, 'revenue' => 0.0 );
		}

		$statuses = array_map(
			static fn ( string $status ): string => str_starts_with( $status, 'wc-' ) ? $status : 'wc-' . $status,
			(array) wc_get_is_paid_statuses()
		);

		$orders  = 0;
		$revenue = 0.0;
		$page    = 1;
		$pages   = 1;

		do {
			$result = wc_get_orders(
				array(
					'limit'        => 200,
					'page'         => $page,
					'paginate'     => true,
					'type'         => 'shop_order',
					'status'       => $statuses,
					'date_created' => $from_gmt . '...' . $to_gmt,
					'orderby'      => 'date',
					'order'        => 'DESC',
				)
			);

			if ( ! is_object( $result ) || ! isset( $result->orders ) ) {
				break;
			}

			$pages = max( 1, (int) ( $result->max_num_pages ?? 1 ) );

			foreach ( (array) $result->orders as $order ) {
				if ( ! is_object( $order ) || ! method_exists( $order, 'get_total' ) ) {
					continue;
				}

				$orders++;
				$revenue += (float) $order->get_total();
			}

			$page++;
		} while ( $page <= min( $pages, 25 ) );

		return array(
			'orders'  => $orders,
			'revenue' => round( $revenue, 2 ),
		);
	}

	public function percentChange( float $current, float $previous ): ?float {
		if ( $previous <= 0.0 ) {
			return null;
		}

		return round( ( ( $current - $previous ) / $previous ) * 100, 1 );
	}

	private function countProducts(): int {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}

		$result = wc_get_products( array( 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'status' => 'publish' ) );
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	private function countOutOfStock(): int {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}

		$result = wc_get_products( array( 'limit' => 1, 'paginate' => true, 'return' => 'ids', 'stock_status' => 'outofstock' ) );
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	private function countPendingApprovals(): int {
		global $wpdb;

		$table = Installer::table( 'approval_queue' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", 'pending' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	private function countUnresolvedSearches(): int {
		global $wpdb;

		$table = Installer::table( 'zero_searches' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE resolved_status = %s", 'unresolved' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	private function countPendingReviews(): int {
		if ( ! function_exists( 'get_comments' ) ) {
			return 0;
		}

		return (int) get_comments(
			array(
				'status' => 'hold',
				'type'   => 'review',
				'count'  => true,
			)
		);
	}
}
