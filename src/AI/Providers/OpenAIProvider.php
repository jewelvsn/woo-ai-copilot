<?php
/**
 * OpenAI provider adapter.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenAIProvider extends OpenAICompatibleProvider {
	private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	public function getId(): string {
		return 'openai';
	}

	public function getLabel(): string {
		return 'OpenAI';
	}

	protected function modelIds(): array {
		return array( 'gpt-4.1-mini', 'gpt-4.1', 'gpt-4o-mini', 'o4-mini' );
	}

	public function getDefaultModel(): string {
		return 'gpt-4.1-mini';
	}

	protected function endpoint(): string {
		return self::ENDPOINT;
	}

	protected function supportsTemperature( string $model ): bool {
		return ! str_starts_with( $model, 'o' );
	}
}
