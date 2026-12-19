<?php
/**
 * PrivacyScrubber unit tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooAICopilot\Core\PrivacyScrubber;

final class PrivacyScrubberTest extends TestCase {
	public function test_redacts_email_phone_and_ip_addresses(): void {
		$input = 'Contact jane.doe@example.com or +1 (555) 123-4567 from 192.168.1.50 about the wool coat.';
		$clean = PrivacyScrubber::scrub( $input );

		$this->assertStringNotContainsString( 'jane.doe@example.com', $clean );
		$this->assertStringNotContainsString( '+1 (555) 123-4567', $clean );
		$this->assertStringNotContainsString( '192.168.1.50', $clean );
		$this->assertStringContainsString( '[redacted]', $clean );
		$this->assertStringContainsString( 'wool coat', $clean );
	}

	public function test_redacts_street_addresses(): void {
		$clean = PrivacyScrubber::scrub( 'Deliver to 123 Main Street before Friday.' );

		$this->assertStringNotContainsString( '123 Main Street', $clean );
		$this->assertStringContainsString( '[redacted]', $clean );
		$this->assertStringContainsString( 'before Friday', $clean );
	}

	public function test_preserves_ordinary_product_copy(): void {
		$input = 'Merino wool coat, hand-stitched in Portugal. Available in three colours.';
		$this->assertSame( $input, PrivacyScrubber::scrub( $input ) );
		$this->assertFalse( PrivacyScrubber::containsPii( $input ) );
		$this->assertTrue( PrivacyScrubber::containsPii( 'Email me at shopper@example.com' ) );
	}

	public function test_scrub_payload_recurses_but_keeps_non_strings(): void {
		$payload = array(
			'sku'        => 'WOOL-001',
			'product_id' => 42,
			'in_stock'   => true,
			'note'       => 'Reply to buyer@example.com',
			'nested'     => array( 'phone' => 'Call +1 555 123 4567 now' ),
		);

		$clean = PrivacyScrubber::scrubPayload( $payload );

		$this->assertSame( 'WOOL-001', $clean['sku'] );
		$this->assertSame( 42, $clean['product_id'] );
		$this->assertTrue( $clean['in_stock'] );
		$this->assertStringNotContainsString( 'buyer@example.com', $clean['note'] );
		$this->assertStringNotContainsString( '555 123 4567', $clean['nested']['phone'] );
	}

	public function test_scrub_search_truncates_to_64_characters(): void {
		$long = PrivacyScrubber::scrubSearch( str_repeat( 'a', 200 ) );

		$this->assertSame( 64, mb_strlen( $long ) );
	}
}
