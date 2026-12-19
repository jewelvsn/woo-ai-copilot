<?php
/**
 * ToolRegistry unit tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\Bridge\ToolRegistry;
use WP_Error;

final class ToolRegistryTest extends TestCase {
	private function registry( mixed &$captured ): ToolRegistry {
		$registry = new ToolRegistry();
		$registry->registerBuiltins(
			static function ( array $input ): array {
				return array( 'briefing' => true, 'input' => $input );
			},
			static function ( array $input ) use ( &$captured ): array {
				$captured = $input;
				return array( 'items' => array(), 'limit' => $input['limit'] );
			},
			static function ( array $input ): array {
				return array( 'scanned' => 0, 'include_products' => $input['include_products'] );
			}
		);

		return $registry;
	}

	public function test_builtins_register_scope_and_read_only_tools(): void {
		$captured = null;
		$scope    = $this->registry( $captured )->scopeDefinition();

		$this->assertSame( 'copilot:read', $scope['id'] );
		$this->assertTrue( $scope['read_only'] );
		$this->assertSame(
			array( 'get_daily_briefing', 'get_zero_result_searches', 'get_catalog_audit' ),
			$scope['tools']
		);
	}

	public function test_call_wraps_content_and_clamps_integer_input(): void {
		$captured = null;
		$result   = $this->registry( $captured )->call( 'get_zero_result_searches', array( 'limit' => 999 ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'get_zero_result_searches', $result['name'] );
		$this->assertSame( 'copilot:read', $result['scope'] );
		$this->assertSame( array( 'limit' => 50 ), $captured );
	}

	public function test_call_applies_boolean_defaults_and_sanitizes_strings(): void {
		$captured = null;
		$registry = $this->registry( $captured );

		$briefing = $registry->call( 'get_daily_briefing' );
		$this->assertIsArray( $briefing );
		$this->assertSame( false, $briefing['content']['input']['force'] );

		$audit = $registry->call( 'get_catalog_audit', array( 'include_products' => 'yes' ) );
		$this->assertIsArray( $audit );
		$this->assertTrue( $audit['content']['include_products'] );
	}

	public function test_unknown_tool_returns_error(): void {
		$captured = null;
		$result   = $this->registry( $captured )->call( 'delete_everything' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_tool_not_found', $result->get_error_code() );
	}

	public function test_invalid_integer_input_returns_error(): void {
		$captured = null;
		$result   = $this->registry( $captured )->call( 'get_zero_result_searches', array( 'limit' => 'many' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_tool_invalid_input', $result->get_error_code() );
	}

	public function test_unknown_input_keys_are_dropped(): void {
		$captured = null;
		$result   = $this->registry( $captured )->call( 'get_zero_result_searches', array( 'limit' => 5, 'evil' => 'x' ) );

		$this->assertIsArray( $result );
		$this->assertSame( array( 'limit' => 5 ), $captured );
	}
}
