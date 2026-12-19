<?php
/**
 * Settings persistence and credential handling tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\Core\Encryption;
use WooAICopilot\Core\Settings;
use WP_Error;

final class SettingsTest extends TestCase {
	private Settings $settings;

	protected function setUp(): void {
		$GLOBALS['wac_test_options'] = array();

		if ( ! ( new Encryption() )->isAvailable() ) {
			$this->markTestSkipped( 'Encryption is unavailable in this PHP build.' );
		}

		$this->settings = new Settings( new Encryption() );
	}

	public function test_api_key_is_encrypted_at_rest_and_hidden_from_public_settings(): void {
		$secret = 'sk-live-secret-' . bin2hex( random_bytes( 6 ) );
		$result = $this->settings->update(
			array(
				'provider' => 'openai',
				'api_keys' => array( 'openai' => $secret ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['api_keys']['openai'] );
		$this->assertStringNotContainsString( $secret, (string) json_encode( $result ) );

		$stored = get_option( 'wac_settings' );
		$this->assertIsArray( $stored );
		$this->assertStringNotContainsString( $secret, (string) $stored['api_keys']['openai'] );
		$this->assertNotSame( $secret, (string) $stored['api_keys']['openai'] );

		$this->assertSame( $secret, $this->settings->getApiKey( 'openai' ) );
		$this->assertFalse( $this->settings->isApiKeyLocked( 'openai' ) );
		$this->assertTrue( $this->settings->providerConfigured() );
	}

	public function test_invalid_ciphertext_marks_key_locked_and_never_returns_it(): void {
		update_option(
			'wac_settings',
			array(
				'provider' => 'openai',
				'api_keys' => array( 'openai' => 'not-a-valid-envelope' ),
			)
		);
		$this->settings->refresh();

		$this->assertTrue( $this->settings->isApiKeyLocked( 'openai' ) );
		$this->assertSame( '', $this->settings->getApiKey( 'openai' ) );

		$public = $this->settings->publicSettings();
		$this->assertTrue( $public['api_keys']['openai'] );
		$this->assertTrue( $public['api_keys_locked']['openai'] );
		$this->assertFalse( $public['provider_configured'] );
	}

	public function test_blank_or_masked_api_key_preserves_existing_key(): void {
		$secret = 'sk-existing-' . bin2hex( random_bytes( 6 ) );

		$this->settings->update( array( 'api_keys' => array( 'openai' => $secret ) ) );
		$this->settings->update( array( 'api_keys' => array( 'openai' => '' ) ) );
		$this->assertSame( $secret, $this->settings->getApiKey( 'openai' ) );

		$this->settings->update( array( 'api_keys' => array( 'openai' => '******' ) ) );
		$this->assertSame( $secret, $this->settings->getApiKey( 'openai' ) );
	}

	public function test_remove_api_keys_clears_stored_key(): void {
		$secret = 'sk-remove-' . bin2hex( random_bytes( 6 ) );

		$this->settings->update( array( 'api_keys' => array( 'openai' => $secret ) ) );
		$this->settings->update( array( 'remove_api_keys' => array( 'openai' ) ) );

		$this->assertSame( '', $this->settings->getApiKey( 'openai' ) );
		$this->assertFalse( $this->settings->providerConfigured() );
	}

	public function test_unsupported_provider_is_rejected_without_writing(): void {
		$result = $this->settings->update( array( 'provider' => 'not-a-provider' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_invalid_provider', $result->get_error_code() );
		$this->assertSame( 'openai', $this->settings->provider() );
	}

	public function test_autopilot_limits_are_clamped_and_review_mode_forced_to_queue(): void {
		$result = $this->settings->update(
			array(
				'autopilot' => array(
					'enabled'    => true,
					'batch_size' => 99,
					'frequency'  => 'every-minute',
					'tasks'      => array(
						'reviews' => array( 'enabled' => true, 'mode' => 'auto_apply' ),
					),
				),
			)
		);

		$this->assertIsArray( $result );
		$autopilot = $this->settings->getAutopilot();

		$this->assertTrue( $autopilot['enabled'] );
		$this->assertSame( 10, $autopilot['batch_size'] );
		$this->assertSame( 'daily', $autopilot['frequency'] );
		$this->assertSame( 'safe_queue', $autopilot['tasks']['reviews']['mode'] );
	}

	public function test_public_settings_never_contain_raw_encrypted_blobs(): void {
		$secret = 'sk-blob-' . bin2hex( random_bytes( 6 ) );
		$this->settings->update( array( 'api_keys' => array( 'anthropic' => $secret ) ) );

		$public = $this->settings->publicSettings();
		$stored = get_option( 'wac_settings' );

		$this->assertIsArray( $public['api_keys'] );
		$this->assertIsBool( $public['api_keys']['anthropic'] );
		$this->assertArrayHasKey( 'api_keys_locked', $public );
		$this->assertStringNotContainsString( (string) $stored['api_keys']['anthropic'], (string) json_encode( $public ) );
	}

	public function test_router_provider_is_accepted_and_persists_router_config(): void {
		$result = $this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'openrouter',
					'base_url' => 'https://openrouter.ai/api/v1/',
					'pricing'  => array( 'input' => 0.5, 'output' => 1.5 ),
				),
				'models'   => array( 'router' => 'anthropic/claude-3.5-sonnet' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'router', $this->settings->provider() );
		$this->assertSame( 'https://openrouter.ai/api/v1', $this->settings->routerBaseUrl() );
		$this->assertSame( 'anthropic/claude-3.5-sonnet', $this->settings->model( 'router' ) );

		$stored = get_option( 'wac_settings' );
		$this->assertSame( 0.5, $stored['router']['pricing']['input'] );
		$this->assertSame( 1.5, $stored['router']['pricing']['output'] );
	}

	public function test_router_requires_valid_base_url_when_selected(): void {
		$result = $this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'custom',
					'base_url' => '',
				),
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_router_base_url_required', $result->get_error_code() );
	}

	public function test_router_preset_fallback_provides_base_url_when_blank(): void {
		$this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'openrouter',
					'base_url' => '',
				),
				'models'   => array( 'router' => 'x' ),
			)
		);

		$this->assertSame( 'https://openrouter.ai/api/v1', $this->settings->routerBaseUrl() );
	}

	public function test_router_invalid_base_url_is_rejected(): void {
		$result = $this->settings->update(
			array(
				'router' => array(
					'base_url' => 'ftp://example.com/v1',
				),
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_invalid_router_base_url', $result->get_error_code() );
	}

	public function test_router_invalid_preset_is_rejected(): void {
		$result = $this->settings->update(
			array(
				'router' => array(
					'preset' => 'azure',
				),
			)
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_invalid_router_preset', $result->get_error_code() );
	}

	public function test_router_api_key_is_encrypted_and_hidden_from_public_settings(): void {
		$secret = 'sk-router-' . bin2hex( random_bytes( 6 ) );
		$this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array( 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1' ),
				'models'   => array( 'router' => 'x' ),
				'api_keys' => array( 'router' => $secret ),
			)
		);

		$this->assertSame( $secret, $this->settings->getApiKey( 'router' ) );

		$public = $this->settings->publicSettings();
		$this->assertTrue( $public['api_keys']['router'] );
		$this->assertArrayHasKey( 'router', $public['api_keys_locked'] );
		$this->assertFalse( $public['api_keys_locked']['router'] );
		$this->assertStringNotContainsString( $secret, (string) json_encode( $public ) );
	}

	public function test_router_provider_configured_requires_model_and_base(): void {
		$this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array( 'preset' => 'openrouter', 'base_url' => 'https://openrouter.ai/api/v1' ),
				'api_keys' => array( 'router' => 'sk-router-test' ),
			)
		);
		$this->assertFalse( $this->settings->providerConfigured(), 'Missing model should leave provider unconfigured.' );

		$this->settings->update( array( 'models' => array( 'router' => 'anthropic/claude-3.5-sonnet' ) ) );
		$this->assertTrue( $this->settings->providerConfigured() );
	}

	public function test_router_pricing_is_clamped_to_non_negative(): void {
		$result = $this->settings->update(
			array(
				'router' => array(
					'pricing' => array( 'input' => -1.5, 'output' => 2.5 ),
				),
			)
		);

		$this->assertIsArray( $result );
		$router = $this->settings->get( 'router' );
		$this->assertSame( 0.0, $router['pricing']['input'] );
		$this->assertSame( 2.5, $router['pricing']['output'] );
	}

	public function test_public_settings_include_router_config_without_secrets(): void {
		$this->settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'openrouter',
					'base_url' => 'https://openrouter.ai/api/v1',
					'pricing'  => array( 'input' => 0.5, 'output' => 1.5 ),
				),
				'models'   => array( 'router' => 'x' ),
				'api_keys' => array( 'router' => 'sk-router-secret' ),
			)
		);

		$public = $this->settings->publicSettings();

		$this->assertSame( 'router', $public['provider'] );
		$this->assertSame( 'openrouter', $public['router']['preset'] );
		$this->assertSame( 'https://openrouter.ai/api/v1', $public['router']['base_url'] );
		$this->assertTrue( $public['api_keys']['router'] );
		$this->assertStringNotContainsString( 'sk-router-secret', (string) json_encode( $public ) );
	}
}
