<?php
/**
 * AI MCP compatibility probe.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Compatibility {
	public const CONTRACT_VERSION = '1.0';

	private const OPTION = 'wac_aivmcp_compatibility';

	private const CACHE_SECONDS = 3600;

	public function detect(): bool {
		return function_exists( 'aivmcp_get_ai_client' );
	}

	public function contractVersion(): string {
		return (string) apply_filters( 'wac_aivmcp_contract_version', self::CONTRACT_VERSION );
	}

	public function isCompatible(): bool {
		if ( ! $this->detect() ) {
			return false;
		}

		$cached = $this->getCachedStatus();
		if ( 'compatible' === ( $cached['status'] ?? '' ) ) {
			$checked = strtotime( (string) ( $cached['checked_at'] ?? '' ) );
			if ( false !== $checked && ( time() - $checked ) < self::CACHE_SECONDS ) {
				return true;
			}
		}

		return 'compatible' === ( $this->refresh()['status'] ?? '' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getCachedStatus(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Probe and persist the current compatibility state.
	 *
	 * @return array<string, mixed>
	 */
	public function refresh(): array {
		$status = $this->probe();
		update_option( self::OPTION, $status, false );

		do_action( 'wac_aivmcp_compatibility_changed', $status );

		return $status;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function probe(): array {
		$base = array(
			'contract_version' => $this->contractVersion(),
			'checked_at'       => gmdate( 'c' ),
		);

		if ( ! $this->detect() ) {
			return array_merge(
				$base,
				array(
					'status' => 'missing',
					'detail' => __( 'AI MCP is not active.', 'woo-ai-copilot' ),
				)
			);
		}

		$aivmcp_version = defined( 'AIVMCP_VERSION' ) ? (string) AIVMCP_VERSION : '';

		if ( '' !== $aivmcp_version && version_compare( $aivmcp_version, '1.0.0', '<' ) ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => sprintf(
						/* translators: %s: AI MCP version */
						__( 'AI MCP %s is older than the required 1.0.0.', 'woo-ai-copilot' ),
						$aivmcp_version
					),
				)
			);
		}

		$declared_contract = defined( 'AIVMCP_CONTRACT_VERSION' ) ? (string) AIVMCP_CONTRACT_VERSION : '';
		$required_major    = explode( '.', $this->contractVersion() )[0];

		if ( '' === $declared_contract ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => __( 'AI MCP does not declare AIVMCP_CONTRACT_VERSION, so compatibility cannot be proven.', 'woo-ai-copilot' ),
				)
			);
		}

		if ( explode( '.', $declared_contract )[0] !== $required_major ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => sprintf(
						/* translators: 1: AI MCP contract version, 2: expected contract version */
						__( 'AI MCP contract %1$s is not compatible with the required contract %2$s.', 'woo-ai-copilot' ),
						$declared_contract,
						$this->contractVersion()
					),
				)
			);
		}

		try {
			$client = aivmcp_get_ai_client();
		} catch ( \Throwable $exception ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => sprintf(
						/* translators: %s: error message */
						__( 'AI MCP client could not be created: %s', 'woo-ai-copilot' ),
						\WooAICopilot\Core\PrivacyScrubber::limit( $exception->getMessage(), 200 )
					),
				)
			);
		}

		if ( is_wp_error( $client ) ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => \WooAICopilot\Core\PrivacyScrubber::limit( $client->get_error_message(), 200 ),
				)
			);
		}

		if ( ! is_object( $client ) ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => __( 'AI MCP returned no client object.', 'woo-ai-copilot' ),
				)
			);
		}

		if ( ! method_exists( $client, 'complete' ) ) {
			return array_merge(
				$base,
				array(
					'status'         => 'incompatible',
					'aivmcp_version' => $aivmcp_version,
					'detail'         => __( 'AI MCP client does not implement complete().', 'woo-ai-copilot' ),
				)
			);
		}

		$configured = true;
		if ( method_exists( $client, 'is_configured' ) ) {
			$configured = (bool) $client->is_configured();
		} elseif ( method_exists( $client, 'isConfigured' ) ) {
			$configured = (bool) $client->isConfigured();
		}

		return array_merge(
			$base,
			array(
				'status'         => $configured ? 'compatible' : 'unconfigured',
				'aivmcp_version' => $aivmcp_version,
				'detail'         => $configured
					? __( 'AI MCP is compatible and ready.', 'woo-ai-copilot' )
					: __( 'AI MCP is compatible but has no provider configured.', 'woo-ai-copilot' ),
			)
		);
	}
}
