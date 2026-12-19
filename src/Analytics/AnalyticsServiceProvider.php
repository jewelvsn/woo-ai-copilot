<?php
/**
 * Analytics service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Analytics;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\AI\CostGuard;
use WooAICopilot\AI\PromptTemplates;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\Installer;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;

final class AnalyticsServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton(
			MetricsCollector::class,
			static fn ( Container $container ): MetricsCollector => new MetricsCollector(
				$container->get( CostGuard::class ),
				$container->get( CatalogScanner::class )
			)
		);

		$container->singleton(
			DailyBriefing::class,
			static fn ( Container $container ): DailyBriefing => new DailyBriefing(
				$container->get( MetricsCollector::class ),
				$container->get( AIService::class ),
				$container->get( PromptTemplates::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$briefing = $container->get( DailyBriefing::class );

		$invalidate = static function () use ( $briefing ): void {
			$briefing->invalidate();
		};

		add_action( 'woocommerce_new_order', $invalidate );
		add_action( 'woocommerce_order_status_changed', $invalidate );
		add_action( 'woocommerce_refund_created', $invalidate );
		add_action( 'woocommerce_delete_product', $invalidate );
		add_action( 'update_option_wac_settings', $invalidate );
		add_action( 'wac_after_queue_apply', $invalidate );

		add_action(
			'wac_prune_retention',
			static function () use ( $container ): void {
				global $wpdb;

				$retention = $container->get( Settings::class )->getRetention();
				$days      = max( 30, (int) ( $retention['usage_days'] ?? 365 ) );
				$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
				$table     = Installer::table( 'usage_logs' );

				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$table} WHERE created_at < %s LIMIT 1000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$cutoff
					)
				);
			}
		);
	}
}
