<?php
/**
 * AI domain service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;
use WooAICopilot\AI\Providers\AnthropicProvider;
use WooAICopilot\AI\Providers\GeminiProvider;
use WooAICopilot\AI\Providers\OpenAIProvider;
use WooAICopilot\AI\Providers\RouterProvider;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;

final class AIServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton(
			ModelPricing::class,
			static fn ( Container $container ): ModelPricing => new ModelPricing( $container->get( Settings::class ) )
		);

		$container->singleton(
			ProviderRegistry::class,
			static function ( Container $container ): ProviderRegistry {
				$registry = new ProviderRegistry();
				$settings = $container->get( Settings::class );

				$registry->register( new OpenAIProvider( $settings ) );
				$registry->register( new GeminiProvider( $settings ) );
				$registry->register( new AnthropicProvider( $settings ) );
				$registry->register( new RouterProvider( $settings ) );

				/**
				 * Register additional AI providers.
				 *
				 * @param ProviderRegistry $registry Provider registry.
				 */
				do_action( 'wac_register_ai_providers', $registry );

				return $registry;
			}
		);

		$container->singleton(
			CostGuard::class,
			static fn ( Container $container ): CostGuard => new CostGuard(
				$container->get( Settings::class ),
				$container->get( ModelPricing::class ),
				$container->get( RedactingLogger::class )
			)
		);

		$container->singleton( PromptTemplates::class, static fn (): PromptTemplates => new PromptTemplates() );

		$container->singleton(
			AIService::class,
			static fn ( Container $container ): AIService => new AIService(
				$container->get( Settings::class ),
				$container->get( ProviderRegistry::class ),
				$container->get( CostGuard::class ),
				$container->get( IntegrationManager::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		// Provider registration and the wac_register_ai_providers action run lazily
		// the first time the registry is resolved.
		unset( $container );
	}
}
