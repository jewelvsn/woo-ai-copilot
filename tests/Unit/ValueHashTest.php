<?php
/**
 * ValueHash unit tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\Queue\ValueHash;

final class ValueHashTest extends TestCase {
	public function test_hash_is_deterministic_for_the_same_value(): void {
		$value = array( 'title' => 'Wool coat', 'description' => "Soft & warm\ncoat" );

		$this->assertSame( ValueHash::make( $value ), ValueHash::make( $value ) );
		$this->assertSame( 64, strlen( ValueHash::make( $value ) ) );
	}

	public function test_hash_changes_when_value_changes(): void {
		$this->assertNotSame( ValueHash::make( 'Wool coat' ), ValueHash::make( 'Wool coats' ) );
		$this->assertNotSame( ValueHash::make( array( 'a' => 1 ) ), ValueHash::make( array( 'a' => '1' ) ) );
		$this->assertNotSame( ValueHash::make( null ), ValueHash::make( '' ) );
	}

	public function test_hash_handles_nested_values_and_unicode(): void {
		$value = array(
			'faq' => array(
				array( 'question' => 'Is it warm?', 'answer' => 'Yes — très chaud.' ),
			),
		);

		$hash = ValueHash::make( $value );

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $hash );
		$this->assertSame( $hash, ValueHash::make( $value ) );
	}
}
