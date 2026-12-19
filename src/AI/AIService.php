<?php
/**
 * AI orchestration: scrub, reserve, call, validate, settle.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;
use WooAICopilot\Core\PrivacyScrubber;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WP_Error;

final class AIService {
	private Settings $settings;

	private ProviderRegistry $registry;

	private CostGuard $cost_guard;

	private IntegrationManager $integration;

	private RedactingLogger $logger;

	public function __construct(
		Settings $settings,
		ProviderRegistry $registry,
		CostGuard $cost_guard,
		IntegrationManager $integration,
		RedactingLogger $logger
	) {
		$this->settings    = $settings;
		$this->registry    = $registry;
		$this->cost_guard  = $cost_guard;
		$this->integration = $integration;
		$this->logger      = $logger;
	}

	/**
	 * Perform a structured AI completion.
	 *
	 * @param AIRequest            $request     Request.
	 * @param string               $action_type Usage log action type.
	 * @param array<string, mixed> $context     Redacted log context.
	 * @return array{data: array<string, mixed>, provider: string, model: string, usage: array<string, mixed>, request_id: string}|WP_Error
	 */
	public function complete( AIRequest $request, string $action_type, array $context = array() ): array|WP_Error {
		$resolved = $this->resolveProvider();
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		/** @var ProviderInterface $provider */
		$provider         = $resolved['provider'];
		$shared_key       = (bool) $resolved['shared_key'];
		$billing_provider = $this->settings->provider();
		$billing_model    = $this->settings->model( $billing_provider );

		if ( '' === $billing_model ) {
			return new WP_Error( 'wac_no_model', __( 'No AI model is configured. Set one in AI Copilot → Settings.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		$system = PrivacyScrubber::scrub( $request->system );
		$prompt = PrivacyScrubber::limit( PrivacyScrubber::scrub( $request->prompt ), 6000 );

		if ( '' === trim( $prompt ) ) {
			return new WP_Error( 'wac_empty_prompt', __( 'The request contained no usable content after privacy scrubbing.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		$estimated_prompt_tokens = AIResponse::estimateTokens( $system . $prompt );
		$max_output_tokens       = (int) ( $request->options['max_tokens'] ?? 1200 );

		$reservation = $this->cost_guard->reserve(
			$billing_provider,
			$billing_model,
			$estimated_prompt_tokens,
			$max_output_tokens,
			$action_type,
			$shared_key
		);

		if ( is_wp_error( $reservation ) ) {
			return $reservation;
		}

		$payload = array(
			'model'       => $billing_model,
			'system'      => $system,
			'prompt'      => $prompt,
			'schema'      => $request->schema,
			'max_tokens'  => $max_output_tokens,
			'temperature' => (float) ( $request->options['temperature'] ?? 0.2 ),
			'timeout'     => (int) ( $request->options['timeout'] ?? 45 ),
			'action_type' => $action_type,
		);

		$result = $provider->complete( $payload );

		if ( is_wp_error( $result ) ) {
			$this->cost_guard->release( $reservation );
			$this->logger->warning(
				'AI provider call failed.',
				array_merge(
					$context,
					array(
						'provider' => $provider->getId(),
						'code'     => $result->get_error_code(),
					)
				)
			);
			return $result;
		}

		$prompt_tokens     = max( 0, (int) ( $result['prompt_tokens'] ?? 0 ) );
		$completion_tokens = max( 0, (int) ( $result['completion_tokens'] ?? 0 ) );

		if ( 0 === $prompt_tokens ) {
			$prompt_tokens = $estimated_prompt_tokens;
		}
		if ( 0 === $completion_tokens ) {
			$completion_tokens = AIResponse::estimateTokens( (string) ( $result['content'] ?? '' ) );
		}

		$reported_cost = isset( $result['cost_usd'] ) && is_numeric( $result['cost_usd'] ) ? (float) $result['cost_usd'] : null;
		$cost_hint     = 'estimated';

		if ( null !== $reported_cost && $shared_key ) {
			$cost_hint = 'estimated_from_mcp';
		} elseif ( null !== $reported_cost ) {
			$cost_hint = 'provider_reported';
		}

		$settlement = $this->cost_guard->settle( $reservation, $prompt_tokens, $completion_tokens, $reported_cost, $cost_hint );
		if ( is_wp_error( $settlement ) ) {
			return $settlement;
		}

		$cost        = (float) $settlement['cost'];
		$cost_source = (string) $settlement['cost_source'];

		$decoded = AIResponse::decode( (string) ( $result['content'] ?? '' ) );
		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		if ( is_array( $request->schema ) && array() !== $request->schema ) {
			$valid = AIResponse::validateSchema( $decoded, $request->schema );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}

		$usage = array(
			'prompt_tokens'     => $prompt_tokens,
			'completion_tokens' => $completion_tokens,
			'cost_usd'          => $cost,
			'cost_source'       => $cost_source,
			'shared_key'        => $shared_key,
		);

		return array(
			'data'       => $decoded,
			'provider'   => $provider->getId(),
			'model'      => (string) ( $result['model'] ?? $billing_model ),
			'usage'      => $usage,
			'request_id' => (string) $reservation['request_id'],
		);
	}

	/**
	 * @return array{provider: ProviderInterface, shared_key: bool}|WP_Error
	 */
	private function resolveProvider(): array|WP_Error {
		if ( $this->integration->isEnabled() ) {
			$gateway = $this->integration->gateway();
			if ( null !== $gateway ) {
				return array(
					'provider'   => $gateway,
					'shared_key' => true,
				);
			}

			return new WP_Error(
				'wac_aivmcp_gateway_unavailable',
				__( 'AI MCP shared routing is enabled, but its client is unavailable. Disable shared-key routing or restore AI MCP.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		$provider_id = $this->settings->provider();
		$provider    = $this->registry->get( $provider_id );

		if ( null === $provider ) {
			return new WP_Error(
				'wac_unknown_provider',
				sprintf(
					/* translators: %s: provider id */
					__( 'The AI provider "%s" is not registered.', 'woo-ai-copilot' ),
					$provider_id
				),
				array( 'status' => 400 )
			);
		}

		return array(
			'provider'   => $provider,
			'shared_key' => false,
		);
	}

	/**
	 * Test the configured provider (or AI MCP gateway).
	 *
	 * @param string|null $provider_id Optional provider id; "aivmcp" tests the shared gateway.
	 * @return true|WP_Error
	 */
	public function testConnection( ?string $provider_id = null ): true|WP_Error {
		$provider_id = $provider_id ? sanitize_key( $provider_id ) : $this->settings->provider();

		if ( 'aivmcp' === $provider_id ) {
			$gateway = $this->integration->gateway();
			if ( null === $gateway ) {
				return new WP_Error( 'wac_aivmcp_unavailable', __( 'AI MCP is not active or compatible.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
			}
			return $gateway->testConnection();
		}

		$provider = $this->registry->get( $provider_id );
		if ( null === $provider ) {
			return new WP_Error( 'wac_unknown_provider', __( 'Unknown AI provider.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		return $provider->testConnection();
	}
}
