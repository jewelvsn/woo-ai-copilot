<?php
/**
 * AI MCP integration service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\Compatibility;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WooAICopilot\Integration\AiMcp\UsageNormalizer;

final class IntegrationServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( Compatibility::class, static fn (): Compatibility => new Compatibility() );
		$container->singleton( UsageNormalizer::class, static fn (): UsageNormalizer => new UsageNormalizer() );

		$container->singleton(
			IntegrationManager::class,
			static fn ( Container $container ): IntegrationManager => new IntegrationManager(
				$container->get( Settings::class ),
				$container->get( Compatibility::class ),
				$container->get( UsageNormalizer::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$manager = $container->get( IntegrationManager::class );

		add_action(
			'update_option_wac_settings',
			static function () use ( $manager ): void {
				$manager->refreshCompatibility();
			}
		);

		add_action(
			'activated_plugin',
			static function ( string $plugin ) use ( $manager ): void {
				if ( false !== strpos( $plugin, 'aivmcp' ) || false !== strpos( $plugin, 'ai-mcp' ) ) {
					$manager->refreshCompatibility();
				}
			}
		);

		add_action(
			'admin_init',
			static function () use ( $manager ): void {
				if ( $manager->isAvailable() && array() === $manager->getCompatibilityStatus() ) {
					$manager->refreshCompatibility();
				}
			}
		);
	}
}
