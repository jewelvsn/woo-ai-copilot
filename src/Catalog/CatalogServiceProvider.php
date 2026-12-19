<?php
/**
 * Catalog service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Catalog;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Catalog\Seo\SeoAdapter;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\RedactingLogger;

final class CatalogServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( JobRepository::class, static fn (): JobRepository => new JobRepository() );

		$container->singleton(
			CatalogScanner::class,
			static fn ( Container $container ): CatalogScanner => new CatalogScanner(
				$container->get( JobRepository::class ),
				$container->get( SeoAdapter::class ),
				$container->get( RedactingLogger::class )
			)
		);

		$container->singleton(
			CatalogOptimizer::class,
			static fn ( Container $container ): CatalogOptimizer => new CatalogOptimizer(
				$container->get( \WooAICopilot\AI\AIService::class ),
				$container->get( \WooAICopilot\AI\PromptTemplates::class ),
				$container->get( \WooAICopilot\Queue\QueueManager::class ),
				$container->get( \WooAICopilot\Core\Settings::class ),
				$container->get( SeoAdapter::class ),
				$container->get( JobRepository::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$scanner   = $container->get( CatalogScanner::class );
		$optimizer = $container->get( CatalogOptimizer::class );

		add_action( 'wac_catalog_scan_batch', array( $scanner, 'processBatch' ), 10, 1 );
		add_action( 'wac_catalog_optimize_batch', array( $optimizer, 'processBatch' ), 10, 1 );

		add_filter( 'woocommerce_product_tabs', array( $this, 'addFaqTab' ), 50 );
	}

	/**
	 * @param array<string, mixed> $tabs Product tabs.
	 * @return array<string, mixed>
	 */
	public function addFaqTab( array $tabs ): array {
		global $product;

		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return $tabs;
		}

		$faq = $this->getFaq( (int) $product->get_id() );
		if ( array() === $faq ) {
			return $tabs;
		}

		$tabs['wac_faq'] = array(
			'title'    => __( 'FAQ', 'woo-ai-copilot' ),
			'priority' => 50,
			'callback' => static function () use ( $faq ): void {
				echo '<h2>' . esc_html__( 'Frequently Asked Questions', 'woo-ai-copilot' ) . '</h2>';
				echo '<div class="wac-faq">';
				foreach ( $faq as $item ) {
					echo '<details class="wac-faq-item">';
					echo '<summary>' . esc_html( (string) $item['question'] ) . '</summary>';
					echo '<p>' . esc_html( (string) $item['answer'] ) . '</p>';
					echo '</details>';
				}
				echo '</div>';
			},
		);

		return $tabs;
	}

	/**
	 * @return array<int, array{question: string, answer: string}>
	 */
	private function getFaq( int $product_id ): array {
		$raw = get_post_meta( $product_id, '_wac_faq', true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$items = array();
		foreach ( $decoded as $item ) {
			if ( is_array( $item ) && isset( $item['question'], $item['answer'] ) ) {
				$items[] = array(
					'question' => (string) $item['question'],
					'answer'   => (string) $item['answer'],
				);
			}
		}

		return $items;
	}
}
