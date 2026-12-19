<?php
/**
 * Typed settings wrapper, including encrypted BYOK credentials.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;
use WP_Error;

final class Settings {
	private const OPTION = 'wac_settings';

	private Encryption $encryption;

	/**
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	public function __construct( Encryption $encryption ) {
		$this->encryption = $encryption;
	}

	/**
	 * @return array<int, string>
	 */
	public static function providers(): array {
		return array( 'openai', 'gemini', 'anthropic', 'router' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'provider'                => 'openai',
			'models'                  => array(
				'openai'    => 'gpt-4.1-mini',
				'gemini'    => 'gemini-2.5-flash',
				'anthropic' => 'claude-sonnet-4-5',
				'router'    => '',
			),
			'api_keys'                => array(
				'openai'    => '',
				'gemini'    => '',
				'anthropic' => '',
				'router'    => '',
			),
			'router'                  => array(
				'preset'   => RouterPresets::CUSTOM,
				'base_url' => '',
				'pricing'  => array(
					'input'  => 0.0,
					'output' => 0.0,
				),
			),
			'use_aivmcp_key'          => false,
			'daily_call_cap'          => 100,
			'monthly_call_cap'        => 2000,
			'daily_budget_usd'        => 5.0,
			'monthly_budget_usd'      => 50.0,
			'brand_voice'             => array(
				'tone'         => 'helpful, expert, warm',
				'audience'     => 'online shoppers',
				'style'        => 'concise, specific, no hype',
				'banned_words' => 'cheap, guaranteed miracle, best ever',
				'language'     => 'en_US',
			),
			'roles'                   => array( 'administrator', 'shop_manager' ),
			'retention'               => array(
				'snapshots_days'  => 30,
				'queue_days'      => 90,
				'zero_search_days'=> 90,
				'zero_search_min_hits' => 2,
				'usage_days'      => 365,
			),
			'autopilot'               => array(
				'enabled'               => false,
				'paused'                => false,
				'pause_reason'          => '',
				'batch_size'            => 5,
				'frequency'             => 'daily',
				'tasks'                 => array(
					'catalog_backfill'    => array( 'enabled' => true, 'mode' => 'safe_queue' ),
					'new_products'        => array( 'enabled' => true, 'mode' => 'safe_queue' ),
					'reviews'             => array( 'enabled' => true, 'mode' => 'safe_queue' ),
					'zero_search_digest'  => array( 'enabled' => true, 'mode' => 'safe_queue' ),
					'daily_briefing'      => array( 'enabled' => true, 'mode' => 'safe_queue' ),
				),
				'excluded_categories'   => array(),
				'excluded_tags'         => array(),
				'excluded_products'     => array(),
			),
			'briefing_cache_hours'    => 6,
			'delete_data_on_uninstall'=> false,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$this->cache = self::merge( self::defaults(), $stored );

		return $this->cache;
	}

	public function refresh(): void {
		$this->cache = null;
	}

	public function get( string $key, mixed $default = null ): mixed {
		$value = $this->all();
		foreach ( explode( '.', $key ) as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
				return $default;
			}
			$value = $value[ $segment ];
		}
		return $value;
	}

	public function provider(): string {
		$provider = (string) $this->get( 'provider', 'openai' );
		return in_array( $provider, self::providers(), true ) ? $provider : 'openai';
	}

	/**
	 * Resolve the router base URL, falling back to the selected preset default.
	 */
	public function routerBaseUrl(): string {
		return self::resolveRouterBaseUrl( (array) $this->get( 'router', array() ) );
	}

	public function model( ?string $provider = null ): string {
		$provider = $provider ?? $this->provider();
		$models   = (array) $this->get( 'models', array() );
		return isset( $models[ $provider ] ) && '' !== $models[ $provider ] ? (string) $models[ $provider ] : '';
	}

	public function getApiKey( string $provider ): string {
		$keys = (array) $this->get( 'api_keys', array() );
		$raw  = isset( $keys[ $provider ] ) ? (string) $keys[ $provider ] : '';

		if ( '' === $raw ) {
			return '';
		}

		try {
			$plain = $this->encryption->decrypt( $raw );
		} catch ( RuntimeException ) {
			return '';
		}

		return $plain ?? '';
	}

	public function hasApiKey( string $provider ): bool {
		if ( (bool) $this->get( 'use_aivmcp_key', false ) && function_exists( 'aivmcp_get_ai_client' ) ) {
			return true;
		}

		$keys = (array) $this->get( 'api_keys', array() );
		return ! empty( $keys[ $provider ] );
	}

	public function isApiKeyLocked( string $provider ): bool {
		$keys = (array) $this->get( 'api_keys', array() );
		$raw  = isset( $keys[ $provider ] ) ? (string) $keys[ $provider ] : '';

		if ( '' === $raw ) {
			return false;
		}

		try {
			return null === $this->encryption->decrypt( $raw );
		} catch ( RuntimeException ) {
			return true;
		}
	}

	public function providerConfigured(): bool {
		if ( (bool) $this->get( 'use_aivmcp_key', false ) && function_exists( 'aivmcp_get_ai_client' ) ) {
			return true;
		}

		$provider = $this->provider();

		if ( 'router' === $provider ) {
			if ( '' === $this->routerBaseUrl() || '' === $this->model( 'router' ) ) {
				return false;
			}

			$preset = RouterPresets::get( (string) $this->get( 'router.preset', RouterPresets::CUSTOM ) );
			if ( ! empty( $preset['key_required'] ) && '' === $this->getApiKey( 'router' ) ) {
				return false;
			}

			return true;
		}

		return '' !== $this->getApiKey( $provider );
	}

	/**
	 * @param array<string, mixed> $input Raw settings input (already unslashed).
	 * @return array<string, mixed>|WP_Error Public settings on success.
	 */
	public function update( array $input ): array|WP_Error {
		$current = $this->all();
		$new     = $current;

		if ( isset( $input['provider'] ) ) {
			$provider = sanitize_key( (string) $input['provider'] );
			if ( ! in_array( $provider, self::providers(), true ) ) {
				return new WP_Error( 'wac_invalid_provider', __( 'Unsupported AI provider.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
			}
			$new['provider'] = $provider;
		}

		if ( isset( $input['router'] ) && is_array( $input['router'] ) ) {
			$router = (array) ( $new['router'] ?? array() );
			$preset = sanitize_key( (string) ( $input['router']['preset'] ?? ( $router['preset'] ?? RouterPresets::CUSTOM ) ) );

			if ( ! RouterPresets::exists( $preset ) ) {
				return new WP_Error( 'wac_invalid_router_preset', __( 'Unsupported router preset.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
			}
			$router['preset'] = $preset;

			if ( array_key_exists( 'base_url', $input['router'] ) ) {
				$raw_base = trim( (string) $input['router']['base_url'] );
				if ( '' === $raw_base ) {
					$router['base_url'] = '';
				} else {
					$normalized = RouterPresets::normalizeBaseUrl( $raw_base );
					if ( '' === $normalized ) {
						return new WP_Error( 'wac_invalid_router_base_url', __( 'Enter a valid HTTP(S) router base URL without credentials, query string, or fragment.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
					}
					$router['base_url'] = $normalized;
				}
			}

			if ( isset( $input['router']['pricing'] ) && is_array( $input['router']['pricing'] ) ) {
				$pricing           = isset( $router['pricing'] ) && is_array( $router['pricing'] ) ? $router['pricing'] : array();
				$pricing['input']  = max( 0.0, round( (float) ( $input['router']['pricing']['input'] ?? 0 ), 4 ) );
				$pricing['output'] = max( 0.0, round( (float) ( $input['router']['pricing']['output'] ?? 0 ), 4 ) );
				$router['pricing'] = $pricing;
			}

			$new['router'] = $router;
		}

		if ( 'router' === $new['provider'] && '' === self::resolveRouterBaseUrl( (array) $new['router'] ) ) {
			return new WP_Error( 'wac_router_base_url_required', __( 'Enter a valid base URL before using the OpenAI-compatible router.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		if ( isset( $input['models'] ) && is_array( $input['models'] ) ) {
			foreach ( self::providers() as $provider ) {
				if ( isset( $input['models'][ $provider ] ) ) {
					$new['models'][ $provider ] = sanitize_text_field( (string) $input['models'][ $provider ] );
				}
			}
		}

		if ( isset( $input['use_aivmcp_key'] ) ) {
			$use = (bool) $input['use_aivmcp_key'];
			if ( $use && ! function_exists( 'aivmcp_get_ai_client' ) ) {
				return new WP_Error( 'wac_aivmcp_missing', __( 'AI MCP was not detected. Install and activate it before enabling shared-key routing.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
			}
			$new['use_aivmcp_key'] = $use;
		}

		foreach ( array( 'daily_call_cap', 'monthly_call_cap' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$new[ $key ] = max( 0, absint( $input[ $key ] ) );
			}
		}

		foreach ( array( 'daily_budget_usd', 'monthly_budget_usd' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$new[ $key ] = max( 0.0, round( (float) $input[ $key ], 4 ) );
			}
		}

		if ( isset( $input['brand_voice'] ) && is_array( $input['brand_voice'] ) ) {
			foreach ( array( 'tone', 'audience', 'style', 'banned_words', 'language' ) as $field ) {
				if ( isset( $input['brand_voice'][ $field ] ) ) {
					$new['brand_voice'][ $field ] = sanitize_text_field( (string) $input['brand_voice'][ $field ] );
				}
			}
		}

		if ( isset( $input['roles'] ) && is_array( $input['roles'] ) ) {
			$available = array_keys( wp_roles()->roles );
			$roles     = array_values( array_intersect( array_map( 'sanitize_key', $input['roles'] ), $available ) );
			if ( ! in_array( 'administrator', $roles, true ) ) {
				$roles[] = 'administrator';
			}
			$new['roles'] = $roles;
		}

		if ( isset( $input['retention'] ) && is_array( $input['retention'] ) ) {
			$retention = $current['retention'];
			$retention['snapshots_days']   = min( 365, max( 1, absint( $input['retention']['snapshots_days'] ?? $retention['snapshots_days'] ) ) );
			$retention['queue_days']       = min( 730, max( 7, absint( $input['retention']['queue_days'] ?? $retention['queue_days'] ) ) );
			$retention['zero_search_days'] = min( 730, max( 7, absint( $input['retention']['zero_search_days'] ?? $retention['zero_search_days'] ) ) );
			$retention['usage_days']       = min( 1095, max( 30, absint( $input['retention']['usage_days'] ?? $retention['usage_days'] ) ) );
			$retention['zero_search_min_hits'] = min( 100, max( 1, absint( $input['retention']['zero_search_min_hits'] ?? $retention['zero_search_min_hits'] ) ) );
			$new['retention'] = $retention;
		}

		if ( isset( $input['autopilot'] ) && is_array( $input['autopilot'] ) ) {
			$new['autopilot'] = $this->sanitizeAutopilot( $input['autopilot'], $current['autopilot'] );
		}

		if ( isset( $input['delete_data_on_uninstall'] ) ) {
			$new['delete_data_on_uninstall'] = (bool) $input['delete_data_on_uninstall'];
		}

		if ( isset( $input['briefing_cache_hours'] ) ) {
			$new['briefing_cache_hours'] = min( 24, max( 1, absint( $input['briefing_cache_hours'] ) ) );
		}

		if ( isset( $input['remove_api_keys'] ) && is_array( $input['remove_api_keys'] ) ) {
			foreach ( self::providers() as $provider ) {
				if ( in_array( $provider, $input['remove_api_keys'], true ) ) {
					$new['api_keys'][ $provider ] = '';
				}
			}
		}

		if ( isset( $input['api_keys'] ) && is_array( $input['api_keys'] ) ) {
			foreach ( self::providers() as $provider ) {
				$value = isset( $input['api_keys'][ $provider ] ) ? trim( (string) $input['api_keys'][ $provider ] ) : '';
				if ( '' === $value || preg_match( '/^\*+$/', $value ) ) {
					continue;
				}

				if ( ! $this->encryption->isAvailable() ) {
					return new WP_Error( 'wac_encryption_unavailable', __( 'No secure encryption extension is available. The API key was not saved.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
				}

				try {
					$new['api_keys'][ $provider ] = $this->encryption->encrypt( $value );
				} catch ( RuntimeException $exception ) {
					return new WP_Error( 'wac_key_encryption_failed', __( 'The API key could not be encrypted and was not saved.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
				}
			}
		}

		update_option( self::OPTION, $new, false );
		$this->cache = null;

		return $this->publicSettings();
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|WP_Error
	 */
	public function updateAutopilot( array $input ): array|WP_Error {
		return $this->update( array( 'autopilot' => $input ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getAutopilot(): array {
		return (array) $this->get( 'autopilot', array() );
	}

	/**
	 * @return array<string, int>
	 */
	public function getRetention(): array {
		return array_map( 'intval', (array) $this->get( 'retention', array() ) );
	}

	public function userCanAccess( ?int $user_id = null ): bool {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		if ( ! user_can( $user, 'manage_woocommerce' ) && ! user_can( $user, 'manage_options' ) ) {
			return false;
		}

		$allowed = array_map( 'sanitize_key', (array) $this->get( 'roles', array( 'administrator' ) ) );
		$roles   = (array) $user->roles;

		return (bool) array_intersect( $allowed, $roles );
	}

	public function brandVoiceText(): string {
		$voice = (array) $this->get( 'brand_voice', array() );
		$lines = array();
		foreach ( array( 'tone', 'audience', 'style', 'banned_words', 'language' ) as $field ) {
			if ( ! empty( $voice[ $field ] ) ) {
				$lines[] = $field . ': ' . $voice[ $field ];
			}
		}
		return implode( '; ', $lines );
	}

	/**
	 * Safe representation for REST/admin. Never exposes encrypted blobs or plaintext keys.
	 *
	 * @return array<string, mixed>
	 */
	public function publicSettings(): array {
		$all = $this->all();

		foreach ( self::providers() as $provider ) {
			$all['api_keys'][ $provider ] = ! empty( $all['api_keys'][ $provider ] );
		}

		$all['api_keys_locked'] = array();
		foreach ( self::providers() as $provider ) {
			$all['api_keys_locked'][ $provider ] = $this->isApiKeyLocked( $provider );
		}

		$all['encryption_available'] = $this->encryption->isAvailable();
		$all['aivmcp_available']     = function_exists( 'aivmcp_get_ai_client' );
		$all['provider_configured']  = $this->providerConfigured();

		return $all;
	}

	/**
	 * @param array<string, mixed> $input
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	private function sanitizeAutopilot( array $input, array $current ): array {
		$out = $current;

		$out['enabled']      = isset( $input['enabled'] ) ? (bool) $input['enabled'] : (bool) $current['enabled'];
		$out['paused']       = isset( $input['paused'] ) ? (bool) $input['paused'] : (bool) $current['paused'];
		$out['pause_reason'] = isset( $input['pause_reason'] ) ? sanitize_text_field( (string) $input['pause_reason'] ) : (string) $current['pause_reason'];
		$out['batch_size']   = min( 10, max( 5, absint( $input['batch_size'] ?? $current['batch_size'] ) ) );

		$frequency = sanitize_key( (string) ( $input['frequency'] ?? $current['frequency'] ) );
		$out['frequency'] = in_array( $frequency, array( 'daily', 'hourly' ), true ) ? $frequency : 'daily';

		if ( isset( $input['tasks'] ) && is_array( $input['tasks'] ) ) {
			foreach ( array( 'catalog_backfill', 'new_products', 'reviews', 'zero_search_digest', 'daily_briefing' ) as $task ) {
				if ( ! isset( $input['tasks'][ $task ] ) ) {
					continue;
				}
				$enabled = ! empty( $input['tasks'][ $task ]['enabled'] );
				$mode    = sanitize_key( (string) ( $input['tasks'][ $task ]['mode'] ?? 'safe_queue' ) );
				if ( ! in_array( $mode, array( 'safe_queue', 'auto_apply' ), true ) ) {
					$mode = 'safe_queue';
				}
				if ( in_array( $task, array( 'reviews', 'zero_search_digest', 'daily_briefing' ), true ) ) {
					$mode = 'safe_queue';
				}
				$out['tasks'][ $task ] = array(
					'enabled' => $enabled,
					'mode'    => $mode,
				);
			}
		}

		foreach ( array( 'excluded_categories', 'excluded_tags', 'excluded_products' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_array( $input[ $key ] ) ) {
				$out[ $key ] = array_values( array_unique( array_filter( array_map( 'absint', $input[ $key ] ) ) ) );
			}
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $router Router settings.
	 */
	private static function resolveRouterBaseUrl( array $router ): string {
		$base_url = RouterPresets::normalizeBaseUrl( (string) ( $router['base_url'] ?? '' ) );
		if ( '' !== $base_url ) {
			return $base_url;
		}

		$preset = RouterPresets::get( (string) ( $router['preset'] ?? RouterPresets::CUSTOM ) );

		return RouterPresets::normalizeBaseUrl( (string) ( $preset['base_url'] ?? '' ) );
	}

	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed> $override
	 * @return array<string, mixed>
	 */
	private static function merge( array $base, array $override ): array {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && self::isAssoc( $base[ $key ] ) ) {
				$base[ $key ] = self::merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	private static function isAssoc( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}
}
