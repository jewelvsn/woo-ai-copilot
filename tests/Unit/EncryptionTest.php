<?php
/**
 * Encryption unit tests.
 *
 * @package WooAICopilot\Tests
 */

declare(strict_types=1);

namespace WooAICopilot\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use WooAICopilot\Core\Encryption;

final class EncryptionTest extends TestCase {
	protected function setUp(): void {
		if ( ! ( new Encryption() )->isAvailable() ) {
			$this->markTestSkipped( 'Neither OpenSSL AES-256-GCM nor Sodium is available.' );
		}
	}

	public function test_round_trip_returns_original_plaintext(): void {
		$encryption = new Encryption();
		$plaintext  = 'sk-test-' . bin2hex( random_bytes( 8 ) );

		$cipher = $encryption->encrypt( $plaintext );

		$this->assertNotSame( $plaintext, $cipher );
		$this->assertStringNotContainsString( $plaintext, $cipher );
		$this->assertSame( $plaintext, $encryption->decrypt( $cipher ) );
	}

	public function test_encrypting_twice_produces_different_ciphertexts(): void {
		$encryption = new Encryption();

		$this->assertNotSame( $encryption->encrypt( 'same-secret' ), $encryption->encrypt( 'same-secret' ) );
	}

	public function test_tampered_envelope_returns_null(): void {
		$encryption = new Encryption();
		$envelope   = json_decode( (string) $encryption->encrypt( 'secret-value' ), true );

		$this->assertIsArray( $envelope );

		$envelope['data'] = base64_encode( 'tampered-ciphertext' );

		$this->assertNull( $encryption->decrypt( (string) json_encode( $envelope ) ) );
	}

	public function test_corrupt_payload_returns_null(): void {
		$encryption = new Encryption();

		$this->assertNull( $encryption->decrypt( 'not-json' ) );
		$this->assertNull( $encryption->decrypt( '' ) );
		$this->assertNull( $encryption->decrypt( '{"v":1,"alg":"openssl-aes-256-gcm","kid":"wrong","iv":"","tag":"","data":""}' ) );
	}

	public function test_empty_plaintext_encrypts_to_empty_string(): void {
		$this->assertSame( '', ( new Encryption() )->encrypt( '' ) );
	}

	public function test_fingerprint_is_stable_and_short(): void {
		$encryption = new Encryption();
		$fingerprint = $encryption->fingerprint();

		$this->assertSame( 16, strlen( $fingerprint ) );
		$this->assertSame( $fingerprint, $encryption->fingerprint() );
		$this->assertSame( $fingerprint, ( new Encryption() )->fingerprint() );
	}
}
