<?php
/**
 * Queue domain service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Catalog\Seo\SeoAdapter;
use WooAICopilot\Core\Container;
use WooAICopilot\Core\Contracts\ServiceProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\Appliers\AltTextApplier;
use WooAICopilot\Queue\Appliers\FaqApplier;
use WooAICopilot\Queue\Appliers\ProductCopyApplier;
use WooAICopilot\Queue\Appliers\ProductMetaApplier;
use WooAICopilot\Queue\Appliers\ReviewReplyApplier;
use WooAICopilot\Queue\Appliers\TaxonomyApplier;

final class QueueServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( SeoAdapter::class, static fn (): SeoAdapter => new SeoAdapter() );

		$container->singleton(
			FieldApplierRegistry::class,
			static function (): FieldApplierRegistry {
				$registry = new FieldApplierRegistry();

				$registry->register( new ProductCopyApplier() );
				$registry->register( new ProductMetaApplier( new SeoAdapter() ) );
				$registry->register( new AltTextApplier() );
				$registry->register( new FaqApplier() );
				$registry->register( new TaxonomyApplier() );
				$registry->register( new ReviewReplyApplier() );

				/**
				 * Register custom field appliers.
				 *
				 * @param FieldApplierRegistry $registry Registry.
				 */
				do_action( 'wac_register_field_appliers', $registry );

				return $registry;
			}
		);

		$container->singleton(
			SnapshotManager::class,
			static fn ( Container $container ): SnapshotManager => new SnapshotManager(
				$container->get( FieldApplierRegistry::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);

		$container->singleton(
			QueueManager::class,
			static fn ( Container $container ): QueueManager => new QueueManager(
				$container->get( FieldApplierRegistry::class ),
				$container->get( SnapshotManager::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$queue = $container->get( QueueManager::class );

		add_action(
			'before_delete_post',
			static function ( int $post_id, $post = null ) use ( $queue ): void {
				$type = is_object( $post ) && isset( $post->post_type ) ? (string) $post->post_type : (string) get_post_type( $post_id );

				if ( 'product' === $type ) {
					$queue->orphanForObject( 'product', $post_id );
				}
			},
			10,
			2
		);

		add_action(
			'wp_trash_post',
			static function ( int $post_id ) use ( $queue ): void {
				if ( 'product' === get_post_type( $post_id ) ) {
					$queue->orphanForObject( 'product', $post_id );
				}
			}
		);

		add_action(
			'delete_attachment',
			static function ( int $attachment_id ) use ( $queue, $container ): void {
				// Active alt-text snapshots reference the attachment inside their snapshot payload.
				// Mark snapshots that captured this attachment as abandoned.
				global $wpdb;
				$table = \WooAICopilot\Core\Installer::table( 'snapshots' );
				$rows  = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, snapshot_json FROM {$table} WHERE status = 'active' AND field_name = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						'alt_text'
					),
					ARRAY_A
				);

				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						$decoded = json_decode( (string) $row['snapshot_json'], true );
						$value   = is_array( $decoded ) ? ( $decoded['value'] ?? null ) : null;
						if ( is_array( $value ) && (int) ( $value['attachment_id'] ?? 0 ) === $attachment_id ) {
							$container->get( SnapshotManager::class )->abandon( (int) $row['id'] );
						}
					}
				}
			}
		);

		add_action(
			'wac_prune_retention',
			static function () use ( $container ): void {
				$container->get( SnapshotManager::class )->pruneExpired();
				$container->get( QueueManager::class )->pruneTerminal();
			}
		);

		$seo = $container->get( SeoAdapter::class );
		$seo->registerFrontendHooks();
	}
}
