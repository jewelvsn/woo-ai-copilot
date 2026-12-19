<?php
/**
 * Router preset and URL normalization tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\Core\RouterPresets;

final class RouterPresetsTest extends TestCase {
	public function test_all_returns_six_presets_including_custom(): void {
		$presets = RouterPresets::all();

		$this->assertCount( 6, $presets );
		$this->assertArrayHasKey( 'openrouter', $presets );
		$this->assertArrayHasKey( 'together', $presets );
		$this->assertArrayHasKey( 'groq', $presets );
		$this->assertArrayHasKey( 'mistral', $presets );
		$this->assertArrayHasKey( 'ollama', $presets );
		$this->assertArrayHasKey( 'custom', $presets );
	}

	public function test_custom_preset_has_empty_base_url_and_optional_key(): void {
		$custom = RouterPresets::get( 'custom' );

		$this->assertSame( '', $custom['base_url'] );
		$this->assertFalse( $custom['key_required'] );
	}

	public function test_openrouter_preset_requires_key_and_has_base_url(): void {
		$preset = RouterPresets::get( 'openrouter' );

		$this->assertSame( 'https://openrouter.ai/api/v1', $preset['base_url'] );
		$this->assertTrue( $preset['key_required'] );
	}

	public function test_ollama_preset_does_not_require_key(): void {
		$preset = RouterPresets::get( 'ollama' );

		$this->assertSame( 'http://localhost:11434/v1', $preset['base_url'] );
		$this->assertFalse( $preset['key_required'] );
	}

	public function test_get_returns_custom_for_unknown_preset(): void {
		$preset = RouterPresets::get( 'does-not-exist' );

		$this->assertSame( '', $preset['base_url'] );
		$this->assertFalse( $preset['key_required'] );
	}

	public function test_exists_returns_true_only_for_known_presets(): void {
		$this->assertTrue( RouterPresets::exists( 'openrouter' ) );
		$this->assertTrue( RouterPresets::exists( 'custom' ) );
		$this->assertFalse( RouterPresets::exists( 'azure' ) );
		$this->assertFalse( RouterPresets::exists( '' ) );
	}

	public function test_normalize_url_strips_trailing_slash(): void {
		$this->assertSame(
			'https://example.com/v1',
			RouterPresets::normalizeBaseUrl( 'https://example.com/v1/' )
		);
	}

	public function test_normalize_url_strips_chat_completions_suffix(): void {
		$this->assertSame(
			'https://example.com/v1',
			RouterPresets::normalizeBaseUrl( 'https://example.com/v1/chat/completions' )
		);
		$this->assertSame(
			'https://example.com/v1',
			RouterPresets::normalizeBaseUrl( 'https://example.com/v1/chat/completions/' )
		);
	}

	public function test_normalize_url_rejects_non_http_schemes(): void {
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'ftp://example.com/v1' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'file:///tmp/x' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'javascript:alert(1)' ) );
	}

	public function test_normalize_url_rejects_embedded_credentials(): void {
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://user:pass@example.com/v1' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://user@example.com/v1' ) );
	}

	public function test_normalize_url_rejects_query_and_fragment(): void {
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://example.com/v1?token=x' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://example.com/v1#frag' ) );
	}

	public function test_normalize_url_rejects_whitespace_and_empty(): void {
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( '' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( '   ' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://exam ple.com' ) );
	}

	public function test_normalize_url_rejects_missing_host(): void {
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'https://' ) );
		$this->assertSame( '', RouterPresets::normalizeBaseUrl( 'not-a-url' ) );
	}

	public function test_normalize_url_accepts_valid_http_and_https(): void {
		$this->assertSame(
			'http://localhost:11434/v1',
			RouterPresets::normalizeBaseUrl( 'http://localhost:11434/v1' )
		);
		$this->assertSame(
			'https://openrouter.ai/api/v1',
			RouterPresets::normalizeBaseUrl( 'https://openrouter.ai/api/v1' )
		);
	}

	public function test_ids_returns_all_keys(): void {
		$this->assertSame(
			array( 'openrouter', 'together', 'groq', 'mistral', 'ollama', 'custom' ),
			RouterPresets::ids()
		);
	}

	public function test_public_list_matches_all(): void {
		$this->assertSame( RouterPresets::all(), RouterPresets::publicList() );
	}
}
