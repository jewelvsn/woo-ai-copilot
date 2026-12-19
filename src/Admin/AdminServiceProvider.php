<?php
/**
 * Admin domain service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Admin\Rest\AutoPilotController;
use WooAICopilot\Admin\Rest\BaseController;
use WooAICopilot\Admin\Rest\CatalogController;
use WooAICopilot\Admin\Rest\DashboardController;
use WooAICopilot\Admin\Rest\HealthController;
use WooAICopilot\Admin\Rest\JobsController;
use WooAICopilot\Admin\Rest\QueueController;
use WooAICopilot\Admin\Rest\ReviewsController;
use WooAICopilot\Admin\Rest\SearchController;
use WooAICopilot\Admin\Rest\SettingsController;
use WooAICopilot\Admin\Rest\SnapshotsController;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;

final class AdminServiceProvider implements ServiceProviderInterface {
	private const CONTROLLERS = array(
		DashboardController::class,
		QueueController::class,
		SnapshotsController::class,
		JobsController::class,
		CatalogController::class,
		SearchController::class,
		ReviewsController::class,
		AutoPilotController::class,
		SettingsController::class,
		HealthController::class,
	);

	public function register( Container $container ): void {
		$container->singleton(
			AdminMenu::class,
			static fn ( Container $container ): AdminMenu => new AdminMenu(
				$container->get( Settings::class ),
				$container->get( IntegrationManager::class )
			)
		);

		$container->singleton(
			DashboardController::class,
			static fn ( Container $c ): DashboardController => new DashboardController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Analytics\DailyBriefing::class ),
				$c->get( \WooAICopilot\Queue\QueueManager::class ),
				$c->get( \WooAICopilot\AI\CostGuard::class ),
				$c->get( IntegrationManager::class ),
				$c->get( \WooAICopilot\AutoPilot\AutoPilotScheduler::class )
			)
		);

		$container->singleton(
			QueueController::class,
			static fn ( Container $c ): QueueController => new QueueController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Queue\QueueManager::class )
			)
		);

		$container->singleton(
			SnapshotsController::class,
			static fn ( Container $c ): SnapshotsController => new SnapshotsController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Queue\SnapshotManager::class )
			)
		);

		$container->singleton(
			JobsController::class,
			static fn ( Container $c ): JobsController => new JobsController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Core\JobRepository::class )
			)
		);

		$container->singleton(
			CatalogController::class,
			static fn ( Container $c ): CatalogController => new CatalogController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Catalog\CatalogScanner::class ),
				$c->get( \WooAICopilot\Catalog\CatalogOptimizer::class )
			)
		);

		$container->singleton(
			SearchController::class,
			static fn ( Container $c ): SearchController => new SearchController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Search\ZeroSearchRepository::class ),
				$c->get( \WooAICopilot\Search\ZeroSearchAnalyzer::class )
			)
		);

		$container->singleton(
			ReviewsController::class,
			static fn ( Container $c ): ReviewsController => new ReviewsController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Reviews\ReviewRepository::class ),
				$c->get( \WooAICopilot\Reviews\ReviewAnalyzer::class )
			)
		);

		$container->singleton(
			AutoPilotController::class,
			static fn ( Container $c ): AutoPilotController => new AutoPilotController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\AutoPilot\AutoPilotScheduler::class ),
				$c->get( \WooAICopilot\AutoPilot\AutoPilotRunner::class )
			)
		);

		$container->singleton(
			SettingsController::class,
			static fn ( Container $c ): SettingsController => new SettingsController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\AI\AIService::class ),
				$c->get( IntegrationManager::class )
			)
		);

		$container->singleton(
			HealthController::class,
			static fn ( Container $c ): HealthController => new HealthController(
				$c->get( Settings::class ),
				$c->get( \WooAICopilot\Core\HealthCheck::class ),
				$c->get( \WooAICopilot\Core\JobRepository::class ),
				$c->get( IntegrationManager::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$container->get( AdminMenu::class )->register();

		add_action(
			'rest_api_init',
			static function () use ( $container ): void {
				foreach ( self::CONTROLLERS as $class ) {
					$controller = $container->get( $class );
					if ( $controller instanceof BaseController ) {
						$controller->register();
					}
				}
			}
		);
	}
}
