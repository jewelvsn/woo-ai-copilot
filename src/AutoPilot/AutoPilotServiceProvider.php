<?php
/**
 * Auto-Pilot service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AutoPilot;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Analytics\DailyBriefing;
use WooAICopilot\Catalog\CatalogOptimizer;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\Async;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WooAICopilot\Queue\QueueManager;
use WooAICopilot\Reviews\ReviewAnalyzer;
use WooAICopilot\Reviews\ReviewRepository;
use WooAICopilot\Search\ZeroSearchAnalyzer;

final class AutoPilotServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton(
			Guardrails::class,
			static fn ( Container $container ): Guardrails => new Guardrails(
				$container->get( Settings::class ),
				$container->get( IntegrationManager::class ),
				$container->get( \WooAICopilot\AI\CostGuard::class )
			)
		);

		$container->singleton(
			AutoPilotRunner::class,
			static fn ( Container $container ): AutoPilotRunner => new AutoPilotRunner(
				$container->get( Guardrails::class ),
				$container->get( CatalogOptimizer::class ),
				$container->get( CatalogScanner::class ),
				$container->get( DailyBriefing::class ),
				$container->get( ZeroSearchAnalyzer::class ),
				$container->get( ReviewRepository::class ),
				$container->get( ReviewAnalyzer::class ),
				$container->get( QueueManager::class ),
				$container->get( RedactingLogger::class )
			)
		);

		$container->singleton(
			AutoPilotScheduler::class,
			static fn ( Container $container ): AutoPilotScheduler => new AutoPilotScheduler(
				$container->get( Settings::class ),
				$container->get( Guardrails::class ),
				$container->get( JobRepository::class ),
				$container->get( IntegrationManager::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$runner    = $container->get( AutoPilotRunner::class );
		$scheduler = $container->get( AutoPilotScheduler::class );
		$jobs      = $container->get( JobRepository::class );

		add_action( 'wac_autopilot_backfill', array( $runner, 'runBackfill' ) );
		add_action( 'wac_autopilot_briefing', array( $runner, 'runBriefing' ) );
		add_action( 'wac_autopilot_zero_search_digest', array( $runner, 'runZeroSearchDigest' ) );
		add_action( 'wac_weekly_audit', array( $runner, 'runWeeklyAudit' ) );
		add_action( 'wac_autopilot_process_review', array( $runner, 'processReview' ) );

		add_action(
			'wac_autopilot_process_product',
			static function ( int $product_id ): void {
				$runner->processProduct( $product_id, 'new_products' );
			}
		);

		add_action(
			'wac_prune_jobs',
			static function () use ( $jobs ): void {
				$jobs->pruneOld( 30 );
			}
		);

		add_action(
			'woocommerce_new_product',
			static function ( int $product_id ) use ( $container ): void {
				$guardrails = $container->get( Guardrails::class );

				if ( QueueManager::isApplying() || ! $guardrails->isEnabled() || ! $guardrails->taskEnabled( 'new_products' ) ) {
					return;
				}

				if ( Async::hasScheduled( 'wac_autopilot_process_product', array( $product_id ) ) ) {
					return;
				}

				Async::enqueue( 'wac_autopilot_process_product', array( $product_id ) );
			}
		);

		add_action(
			'comment_post',
			static function ( int $comment_id, $approved ) use ( $container ): void {
				if ( 1 !== (int) $approved ) {
					return;
				}

				$comment = get_comment( $comment_id );

				if ( ! $comment instanceof \WP_Comment || 'review' !== (string) $comment->comment_type ) {
					return;
				}

				$guardrails = $container->get( Guardrails::class );

				if ( ! $guardrails->isEnabled() || ! $guardrails->taskEnabled( 'reviews' ) ) {
					return;
				}

				if ( Async::hasScheduled( 'wac_autopilot_process_review', array( $comment_id ) ) ) {
					return;
				}

				Async::enqueue( 'wac_autopilot_process_review', array( $comment_id ) );
			},
			10,
			2
		);

		add_action( 'admin_init', array( $scheduler, 'sync' ) );
		add_action( 'update_option_wac_settings', array( $scheduler, 'sync' ) );
	}
}
