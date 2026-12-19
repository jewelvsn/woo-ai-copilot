<?php
/**
 * Search domain service provider.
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
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\QueueManager;

final class SearchServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( ZeroSearchRepository::class, static fn (): ZeroSearchRepository => new ZeroSearchRepository() );

		$container->singleton(
			ZeroSearchTracker::class,
			static fn ( Container $container ): ZeroSearchTracker => new ZeroSearchTracker(
				$container->get( ZeroSearchRepository::class )
			)
		);

		$container->singleton(
			ZeroSearchAnalyzer::class,
			static fn ( Container $container ): ZeroSearchAnalyzer => new ZeroSearchAnalyzer(
				$container->get( AIService::class ),
				$container->get( PromptTemplates::class ),
				$container->get( ZeroSearchRepository::class ),
				$container->get( QueueManager::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$tracker = $container->get( ZeroSearchTracker::class );

		add_action( 'woocommerce_no_products_found', array( $tracker, 'trackNoResults' ) );

		add_action(
			'wac_prune_retention',
			static function () use ( $container ): void {
				$settings  = $container->get( Settings::class );
				$retention = $settings->getRetention();

				$container->get( ZeroSearchRepository::class )->prune(
					(int) ( $retention['zero_search_days'] ?? 90 ),
					(int) ( $retention['zero_search_min_hits'] ?? 2 )
				);
			}
		);
	}
}
