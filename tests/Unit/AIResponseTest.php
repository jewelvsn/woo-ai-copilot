<?php
/**
 * AIResponse decoding and schema validation tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\AI\AIResponse;
use WP_Error;

final class AIResponseTest extends TestCase {
	/**
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		return array(
			'type'                 => 'object',
			'required'             => array( 'headline', 'items' ),
			'additionalProperties' => false,
			'properties'           => array(
				'headline' => array(
					'type'      => 'string',
					'minLength' => 3,
					'maxLength' => 10,
				),
				'items'    => array(
					'type'     => 'array',
					'maxItems' => 2,
					'items'    => array( 'type' => 'string' ),
				),
			),
		);
	}

	public function test_decode_accepts_plain_json(): void {
		$decoded = AIResponse::decode( '{"headline":"Hello","items":["a"]}' );

		$this->assertIsArray( $decoded );
		$this->assertSame( 'Hello', $decoded['headline'] );
	}

	public function test_decode_strips_markdown_fences(): void {
		$decoded = AIResponse::decode( "```json\n{\"headline\":\"Hello\"}\n```" );

		$this->assertIsArray( $decoded );
		$this->assertSame( array( 'headline' => 'Hello' ), $decoded );
	}

	public function test_decode_rejects_prose(): void {
		$decoded = AIResponse::decode( 'Sure! Here is the JSON you asked for.' );

		$this->assertInstanceOf( WP_Error::class, $decoded );
		$this->assertSame( 'wac_invalid_ai_json', $decoded->get_error_code() );
	}

	public function test_validate_schema_accepts_valid_payload(): void {
		$payload = array(
			'headline' => 'Wool coats',
			'items'    => array( 'warm', 'durable' ),
		);

		$this->assertTrue( AIResponse::validateSchema( $payload, $this->schema() ) );
	}

	public function test_validate_schema_reports_missing_required_field(): void {
		$result = AIResponse::validateSchema( array( 'headline' => 'Wool coats' ), $this->schema() );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_ai_schema_required', $result->get_error_code() );
	}

	public function test_validate_schema_reports_extra_property(): void {
		$result = AIResponse::validateSchema(
			array(
				'headline' => 'Wool coats',
				'items'    => array(),
				'extra'    => true,
			),
			$this->schema()
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_ai_schema_additional', $result->get_error_code() );
	}

	public function test_validate_schema_checks_length_and_item_types(): void {
		$too_long = AIResponse::validateSchema(
			array(
				'headline' => 'This headline is far too long',
				'items'    => array(),
			),
			$this->schema()
		);
		$this->assertInstanceOf( WP_Error::class, $too_long );
		$this->assertSame( 'wac_ai_schema_length', $too_long->get_error_code() );

		$bad_item = AIResponse::validateSchema(
			array(
				'headline' => 'Coats',
				'items'    => array( 42 ),
			),
			$this->schema()
		);
		$this->assertInstanceOf( WP_Error::class, $bad_item );
		$this->assertSame( 'wac_ai_schema_type', $bad_item->get_error_code() );
	}

	public function test_validate_schema_enforces_max_items(): void {
		$result = AIResponse::validateSchema(
			array(
				'headline' => 'Coats',
				'items'    => array( 'a', 'b', 'c' ),
			),
			$this->schema()
		);

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wac_ai_schema_items', $result->get_error_code() );
	}

	public function test_estimate_tokens_rounds_up(): void {
		$this->assertSame( 2, AIResponse::estimateTokens( '12345678' ) );
		$this->assertSame( 1, AIResponse::estimateTokens( '' ) );
	}
}
