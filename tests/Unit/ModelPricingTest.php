<?php
/**
 * ModelPricing unit tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\AI\ModelPricing;
use WooAICopilot\Core\Encryption;
use WooAICopilot\Core\Settings;
use WP_Error;

final class ModelPricingTest extends TestCase {
	public function test_known_model_returns_configured_pricing(): void {
		$pricing = ( new ModelPricing() )->getPricing( 'openai', 'gpt-4.1-mini' );

		$this->assertSame( array( 'input' => 0.40, 'output' => 1.60 ), $pricing );
	}

	public function test_unknown_model_returns_error(): void {
		$result = ( new ModelPricing() )->getPricing( 'openai', 'made-up-model' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_unknown_model_pricing', $result->get_error_code() );
	}

	public function test_estimate_and_actual_cost_use_per_million_token_prices(): void {
		$pricing = new ModelPricing();

		$this->assertEqualsWithDelta(
			0.40,
			$pricing->estimateCost( 'openai', 'gpt-4.1-mini', 1_000_000, 0 ),
			1e-9
		);

		$this->assertEqualsWithDelta(
			2.00,
			$pricing->actualCost( 'openai', 'gpt-4.1-mini', 1_000_000, 1_000_000 ),
			1e-9
		);
	}

	public function test_cost_propagates_unknown_model_error(): void {
		$result = ( new ModelPricing() )->estimateCost( 'anthropic', 'unknown-model', 100, 100 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_unknown_model_pricing', $result->get_error_code() );
	}

	public function test_router_with_configured_pricing_returns_user_prices(): void {
		if ( ! ( new Encryption() )->isAvailable() ) {
			$this->markTestSkipped( 'Encryption is unavailable in this PHP build.' );
		}

		$GLOBALS['wac_test_options'] = array();
		$settings                    = new Settings( new Encryption() );
		$settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'openrouter',
					'base_url' => 'https://openrouter.ai/api/v1',
					'pricing'  => array( 'input' => 0.25, 'output' => 0.75 ),
				),
			)
		);

		$pricing = new ModelPricing( $settings );
		$result  = $pricing->getPricing( 'router', 'any-model' );

		$this->assertIsArray( $result );
		$this->assertSame( 0.25, $result['input'] );
		$this->assertSame( 0.75, $result['output'] );
	}

	public function test_router_without_pricing_returns_unknown_error(): void {
		if ( ! ( new Encryption() )->isAvailable() ) {
			$this->markTestSkipped( 'Encryption is unavailable in this PHP build.' );
		}

		$GLOBALS['wac_test_options'] = array();
		$settings                    = new Settings( new Encryption() );
		$settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'openrouter',
					'base_url' => 'https://openrouter.ai/api/v1',
					'pricing'  => array( 'input' => 0.0, 'output' => 0.0 ),
				),
			)
		);

		$pricing = new ModelPricing( $settings );
		$result  = $pricing->getPricing( 'router', 'any-model' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_unknown_model_pricing', $result->get_error_code() );
	}

	public function test_router_estimate_cost_with_user_pricing(): void {
		if ( ! ( new Encryption() )->isAvailable() ) {
			$this->markTestSkipped( 'Encryption is unavailable in this PHP build.' );
		}

		$GLOBALS['wac_test_options'] = array();
		$settings                    = new Settings( new Encryption() );
		$settings->update(
			array(
				'provider' => 'router',
				'router'   => array(
					'preset'   => 'custom',
					'base_url' => 'https://example.com/v1',
					'pricing'  => array( 'input' => 1.0, 'output' => 2.0 ),
				),
			)
		);

		$pricing = new ModelPricing( $settings );

		$this->assertEqualsWithDelta(
			3.0,
			$pricing->estimateCost( 'router', 'any-model', 1_000_000, 1_000_000 ),
			1e-9
		);
	}

	public function test_router_without_settings_returns_unknown_error(): void {
		$pricing = new ModelPricing();
		$result  = $pricing->getPricing( 'router', 'any-model' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_unknown_model_pricing', $result->get_error_code() );
	}

	public function test_catalog_filter_can_supply_router_pricing(): void {
		$filter = static function ( array $catalog ): array {
			$catalog['router'] = array(
				'filtered-model' => array( 'input' => 0.1, 'output' => 0.2 ),
			);
			return $catalog;
		};

		add_filter( 'wac_model_pricing', $filter );
		try {
			$pricing = new ModelPricing();
			$result  = $pricing->getPricing( 'router', 'filtered-model' );

			$this->assertIsArray( $result );
			$this->assertSame( 0.1, $result['input'] );
			$this->assertSame( 0.2, $result['output'] );
		} finally {
			remove_filter( 'wac_model_pricing', $filter );
		}
	}
}
