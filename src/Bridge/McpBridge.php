<?php
/**
 * Symmetric read-only bridge into AI MCP.
 *
 * Registers the copilot:read scope and three aggregate, read-only tools when
 * AI MCP exposes its registration hooks. Never modifies store data.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Bridge;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Analytics\DailyBriefing;
use WooAICopilot\Catalog\CatalogScanner;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Search\ZeroSearchRepository;
use WP_Error;

final class McpBridge {
	private ToolRegistry $registry;

	private DailyBriefing $briefing;

	private ZeroSearchRepository $searches;

	private CatalogScanner $scanner;

	private Settings $settings;

	private RedactingLogger $logger;

	public function __construct(
		ToolRegistry $registry,
		DailyBriefing $briefing,
		ZeroSearchRepository $searches,
		CatalogScanner $scanner,
		Settings $settings,
		RedactingLogger $logger
	) {
		$this->registry = $registry;
		$this->briefing = $briefing;
		$this->searches = $searches;
		$this->scanner  = $scanner;
		$this->settings = $settings;
		$this->logger   = $logger;

		$this->registry->registerBuiltins(
			array( $this, 'toolDailyBriefing' ),
			array( $this, 'toolZeroSearches' ),
			array( $this, 'toolCatalogAudit' )
		);
	}

	public function isAiMcpDetected(): bool {
		return function_exists( 'aivmcp_get_ai_client' ) || defined( 'AIVMCP_VERSION' );
	}

	public function register(): void {
		if ( ! $this->isAiMcpDetected() ) {
			return;
		}

		add_action( 'aivmcp_register_mcp_scopes', array( $this, 'onRegisterScopes' ), 10, 1 );
		add_action( 'aivmcp_register_mcp_tools', array( $this, 'onRegisterTools' ), 10, 1 );
	}

	/**
	 * AI MCP scope registration hook.
	 *
	 * Accepts a registry object exposing add_scope()/register_scope(), or a
	 * callable/function-based registration API.
	 *
	 * @param mixed $registry Registry passed by AI MCP.
	 */
	public function onRegisterScopes( mixed $registry = null ): void {
		$scope = $this->registry->scopeDefinition();

		if ( is_object( $registry ) && method_exists( $registry, 'add_scope' ) ) {
			$registry->add_scope( $scope );
			return;
		}

		if ( is_object( $registry ) && method_exists( $registry, 'register_scope' ) ) {
			$registry->register_scope( $scope );
			return;
		}

		if ( function_exists( 'aivmcp_register_mcp_scope' ) ) {
			aivmcp_register_mcp_scope( $scope );
		}
	}

	/**
	 * AI MCP tool registration hook.
	 *
	 * @param mixed $registry Registry passed by AI MCP.
	 */
	public function onRegisterTools( mixed $registry = null ): void {
		foreach ( $this->registry->getTools() as $tool ) {
			$definition = array(
				'name'         => (string) $tool['name'],
				'description'  => (string) $tool['description'],
				'scope'        => (string) $tool['scope'],
				'read_only'    => true,
				'input_schema' => $tool['input_schema'],
				'callback'     => function ( array $input = array() ) use ( $tool ): array|WP_Error {
					return $this->registry->call( (string) $tool['name'], $input );
				},
			);

			if ( is_object( $registry ) && method_exists( $registry, 'add_tool' ) ) {
				$registry->add_tool( $definition );
				continue;
			}

			if ( is_object( $registry ) && method_exists( $registry, 'register_tool' ) ) {
				$registry->register_tool( $definition );
				continue;
			}

			if ( is_object( $registry ) && method_exists( $registry, 'register' ) ) {
				$registry->register( $definition );
				continue;
			}

			if ( function_exists( 'aivmcp_register_mcp_tool' ) ) {
				aivmcp_register_mcp_tool( $definition );
			}
		}
	}

	/**
	 * @param array<string, mixed> $input Tool input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function toolDailyBriefing( array $input = array() ): array|WP_Error {
		$result = $this->briefing->get( ! empty( $input['force'] ) );

		return array(
			'date'         => (string) ( $result['date'] ?? '' ),
			'generated_at' => (string) ( $result['generated_at'] ?? '' ),
			'metrics'      => is_array( $result['metrics'] ?? null ) ? $result['metrics'] : array(),
			'ai'           => is_array( $result['ai'] ?? null ) ? $result['ai'] : null,
			'ai_error'     => is_array( $result['ai_error'] ?? null ) ? $result['ai_error'] : null,
			'provider'     => $result['provider'] ?? null,
			'model'        => $result['model'] ?? null,
		);
	}

	/**
	 * @param array<string, mixed> $input Tool input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function toolZeroSearches( array $input = array() ): array|WP_Error {
		$limit = max( 1, min( 50, (int) ( $input['limit'] ?? 20 ) ) );
		$rows  = $this->searches->top( $limit, true );

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'id'               => (int) $row['id'],
				'query_term'       => (string) $row['query_term'],
				'hit_count'        => (int) $row['hit_count'],
				'last_searched_at' => (string) $row['last_searched_at'],
				'resolved_status'  => (string) $row['resolved_status'],
				'suggestion'       => is_array( $row['suggestion'] ?? null ) ? $row['suggestion'] : null,
			);
		}

		return array(
			'total' => count( $items ),
			'items' => $items,
		);
	}

	/**
	 * @param array<string, mixed> $input Tool input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function toolCatalogAudit( array $input = array() ): array|WP_Error {
		$summary = $this->scanner->getSummary();

		$out = array(
			'scanned'    => (int) ( $summary['scanned'] ?? 0 ),
			'total'      => (int) ( $summary['total'] ?? 0 ),
			'issues'     => is_array( $summary['issues'] ?? null ) ? $summary['issues'] : array(),
			'complete'   => (bool) ( $summary['complete'] ?? false ),
			'started_at' => (string) ( $summary['started_at'] ?? '' ),
			'updated_at' => (string) ( $summary['updated_at'] ?? '' ),
		);

		if ( ! isset( $input['include_products'] ) || ! empty( $input['include_products'] ) ) {
			$out['product_ids'] = array_slice(
				array_map( 'intval', is_array( $summary['product_ids'] ?? null ) ? $summary['product_ids'] : array() ),
				0,
				100
			);
		}

		return $out;
	}
}
