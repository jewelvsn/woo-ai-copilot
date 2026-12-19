<?php
/**
 * AI MCP bridge service provider.
 *
 * The bridge is bound only when AI MCP is detected and compatible. Missing or
 * incompatible AI MCP never breaks WooCommerce or the standalone plugin.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Bridge;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Analytics\DailyBriefing;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WooAICopilot\Search\ZeroSearchRepository;

final class BridgeServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( ToolRegistry::class, static fn (): ToolRegistry => new ToolRegistry() );

		$container->singleton(
			McpBridge::class,
			static fn ( Container $container ): McpBridge => new McpBridge(
				$container->get( ToolRegistry::class ),
				$container->get( DailyBriefing::class ),
				$container->get( ZeroSearchRepository::class ),
				$container->get( CatalogScanner::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$integration = $container->get( IntegrationManager::class );

		if ( ! $integration->isAvailable() ) {
			return;
		}

		$status = $integration->getCompatibilityStatus();

		if ( 'compatible' === (string) ( $status['status'] ?? '' ) ) {
			$container->get( McpBridge::class )->register();
			return;
		}

		add_action(
			'admin_notices',
			static function () use ( $status ): void {
				if ( ! current_user_can( 'manage_woocommerce' ) ) {
					return;
				}

				echo '<div class="notice notice-warning"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: compatibility detail */
						__( 'WooCommerce AI Store Copilot: AI MCP is active but not compatible, so the read-only bridge is disabled. %s', 'woo-ai-copilot' ),
						(string) ( $status['detail'] ?? '' )
					)
				);
				echo '</p></div>';
			}
		);
	}
}
