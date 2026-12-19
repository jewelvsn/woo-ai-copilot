<?php
/**
 * Reviews domain service provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Reviews;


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

final class ReviewsServiceProvider implements ServiceProviderInterface {
	public function register( Container $container ): void {
		$container->singleton( ReviewRepository::class, static fn (): ReviewRepository => new ReviewRepository() );

		$container->singleton(
			ReviewAnalyzer::class,
			static fn ( Container $container ): ReviewAnalyzer => new ReviewAnalyzer(
				$container->get( ReviewRepository::class ),
				$container->get( AIService::class ),
				$container->get( PromptTemplates::class ),
				$container->get( QueueManager::class ),
				$container->get( Settings::class ),
				$container->get( RedactingLogger::class )
			)
		);
	}

	public function boot( Container $container ): void {
		$repository = $container->get( ReviewRepository::class );

		add_action(
			'comment_post',
			static function ( int $comment_id, $approved ) use ( $repository ): void {
				if ( 1 !== (int) $approved ) {
					return;
				}

				$comment = get_comment( $comment_id );

				if ( $comment instanceof \WP_Comment && 'review' === (string) $comment->comment_type ) {
					delete_post_meta( (int) $comment->comment_post_ID, '_wac_review_digest' );
				}
			},
			10,
			2
		);
	}
}
