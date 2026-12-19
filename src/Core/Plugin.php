<?php
/**
 * Plugin orchestrator.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Admin\AdminServiceProvider;
use WooAICopilot\AI\AIServiceProvider;
use WooAICopilot\Analytics\AnalyticsServiceProvider;
use WooAICopilot\AutoPilot\AutoPilotServiceProvider;
use WooAICopilot\Bridge\BridgeServiceProvider;
use WooAICopilot\Catalog\CatalogServiceProvider;
use WooAICopilot\Integration\IntegrationServiceProvider;
use WooAICopilot\Queue\QueueServiceProvider;
use WooAICopilot\Reviews\ReviewsServiceProvider;
use WooAICopilot\Search\SearchServiceProvider;

final class Plugin {
	private static ?self $instance = null;

	private Container $container;

	private bool $booted = false;

	/**
	 * @var array<int, class-string>
	 */
	private array $providers = array(
		AIServiceProvider::class,
		IntegrationServiceProvider::class,
		QueueServiceProvider::class,
		CatalogServiceProvider::class,
		AnalyticsServiceProvider::class,
		SearchServiceProvider::class,
		ReviewsServiceProvider::class,
		AutoPilotServiceProvider::class,
		AdminServiceProvider::class,
		BridgeServiceProvider::class,
	);

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function container(): Container {
		return $this->container;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		$this->container = new Container();

		$this->registerCoreServices();

		$instances = array();
		foreach ( $this->providers as $provider_class ) {
			$provider = new $provider_class();
			if ( ! $provider instanceof Contracts\ServiceProviderInterface ) {
				continue;
			}
			$provider->register( $this->container );
			$instances[] = $provider;
		}

		foreach ( $instances as $provider ) {
			$provider->boot( $this->container );
		}

		add_action( 'admin_init', array( Installer::class, 'maybeUpgrade' ) );
		Installer::scheduleMaintenance();

		add_filter( 'plugin_action_links_' . plugin_basename( WAC_FILE ), array( $this, 'actionLinks' ) );

		do_action( 'wac_loaded', $this );
	}

	private function registerCoreServices(): void {
		$this->container->singleton( Encryption::class, static fn (): Encryption => new Encryption() );

		$this->container->singleton(
			Settings::class,
			fn ( Container $container ): Settings => new Settings( $container->get( Encryption::class ) )
		);

		$this->container->singleton( RedactingLogger::class, static fn (): RedactingLogger => new RedactingLogger() );

		$this->container->singleton(
			HealthCheck::class,
			fn ( Container $container ): HealthCheck => new HealthCheck( $container->get( Settings::class ) )
		);
	}

	/**
	 * @param array<int, string> $links
	 * @return array<int, string>
	 */
	public function actionLinks( array $links ): array {
		$url = admin_url( 'admin.php?page=wac-copilot' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'AI Copilot', 'woo-ai-copilot' ) . '</a>' );
		return $links;
	}
}
