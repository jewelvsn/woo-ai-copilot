<?php
/**
 * Read-only MCP tool registry. Tools never mutate store data.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Bridge;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class ToolRegistry {
	public const SCOPE = 'copilot:read';

	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $tools = array();

	public function registerBuiltins(
		callable $daily_briefing,
		callable $zero_searches,
		callable $catalog_audit
	): void {
		$this->register(
			array(
				'name'         => 'get_daily_briefing',
				'description'  => __( 'Return the latest WooCommerce AI Copilot daily briefing: aggregate revenue and order metrics, catalog audit counts, pending approvals, and the optional AI narrative. No customer data is included.', 'woo-ai-copilot' ),
				'scope'        => self::SCOPE,
				'read_only'    => true,
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'force' => array(
							'type'        => 'boolean',
							'description' => 'Regenerate the briefing instead of using today\'s cached copy.',
							'default'     => false,
						),
					),
					'additionalProperties' => false,
				),
				'callback'     => $daily_briefing,
			)
		);

		$this->register(
			array(
				'name'         => 'get_zero_result_searches',
				'description'  => __( 'Return the most frequent storefront searches that returned no products, with hit counts and any generated fix suggestions. Search terms are privacy-scrubbed.', 'woo-ai-copilot' ),
				'scope'        => self::SCOPE,
				'read_only'    => true,
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'limit' => array(
							'type'        => 'integer',
							'description' => 'Maximum number of terms to return (1-50).',
							'minimum'     => 1,
							'maximum'     => 50,
							'default'     => 20,
						),
					),
					'additionalProperties' => false,
				),
				'callback'     => $zero_searches,
			)
		);

		$this->register(
			array(
				'name'         => 'get_catalog_audit',
				'description'  => __( 'Return the latest catalog audit summary: products scanned, per-issue counts (SEO, descriptions, alt text, FAQ, missing images), and the IDs of products with issues.', 'woo-ai-copilot' ),
				'scope'        => self::SCOPE,
				'read_only'    => true,
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'include_products' => array(
							'type'        => 'boolean',
							'description' => 'Include up to 100 affected product IDs.',
							'default'     => true,
						),
					),
					'additionalProperties' => false,
				),
				'callback'     => $catalog_audit,
			)
		);
	}

	/**
	 * @param array<string, mixed> $definition Tool definition.
	 */
	public function register( array $definition ): void {
		$name = isset( $definition['name'] ) ? sanitize_key( (string) $definition['name'] ) : '';

		if ( '' === $name ) {
			return;
		}

		$this->tools[ $name ] = $definition;
	}

	/**
	 * All registered tools, keyed by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getTools(): array {
		return $this->tools;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get( string $name ): ?array {
		return $this->tools[ $name ] ?? null;
	}

	public function scopeDefinition(): array {
		return array(
			'id'          => self::SCOPE,
			'label'       => __( 'WooCommerce AI Copilot (read-only)', 'woo-ai-copilot' ),
			'description' => __( 'Read-only access to aggregate store metrics, zero-result searches, and catalog audit summaries. Cannot modify products, orders, or settings.', 'woo-ai-copilot' ),
			'read_only'   => true,
			'tools'       => array_keys( $this->tools ),
		);
	}

	/**
	 * Execute a tool. Input is sanitized before the callback runs.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function call( string $name, array $input = array() ): array|WP_Error {
		$tool = $this->get( $name );

		if ( null === $tool || ! isset( $tool['callback'] ) || ! is_callable( $tool['callback'] ) ) {
			return new WP_Error( 'wac_tool_not_found', __( 'That MCP tool is not registered.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$clean = $this->sanitizeInput( $tool, $input );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}

		$result = call_user_func( $tool['callback'], $clean );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'name'    => (string) $tool['name'],
			'scope'   => (string) $tool['scope'],
			'content' => is_array( $result ) ? $result : array( 'value' => $result ),
		);
	}

	/**
	 * @param array<string, mixed> $tool  Tool definition.
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>|WP_Error
	 */
	private function sanitizeInput( array $tool, array $input ): array|WP_Error {
		$schema     = is_array( $tool['input_schema'] ?? null ) ? $tool['input_schema'] : array();
		$properties = is_array( $schema['properties'] ?? null ) ? $schema['properties'] : array();
		$clean      = array();

		foreach ( $properties as $key => $property ) {
			if ( ! array_key_exists( $key, $input ) ) {
				if ( array_key_exists( 'default', $property ) ) {
					$clean[ $key ] = $property['default'];
				}
				continue;
			}

			$type  = (string) ( $property['type'] ?? 'string' );
			$value = $input[ $key ];

			if ( 'boolean' === $type ) {
				$value = (bool) $value;
			} elseif ( 'integer' === $type ) {
				if ( ! is_numeric( $value ) ) {
					return new WP_Error( 'wac_tool_invalid_input', sprintf( /* translators: %s: field name */ __( 'The field "%s" must be an integer.', 'woo-ai-copilot' ), (string) $key ), array( 'status' => 400 ) );
				}
				$value = (int) $value;
				$value = max( (int) ( $property['minimum'] ?? $value ), min( (int) ( $property['maximum'] ?? $value ), $value ) );
			} else {
				$value = sanitize_text_field( (string) $value );
			}

			$clean[ $key ] = $value;
		}

		return $clean;
	}
}
