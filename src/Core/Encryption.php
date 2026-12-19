<?php
/**
 * Authenticated encryption for stored provider credentials.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use RuntimeException;

final class Encryption {
	private const CIPHER = 'aes-256-gcm';
	private const VERSION = 1;

	public function isAvailable(): bool {
		return ( function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true ) )
			|| function_exists( 'sodium_crypto_secretbox' );
	}

	public function fingerprint(): string {
		return substr( hash_hmac( 'sha256', 'wac-api-key-v1', $this->secret() ), 0, 16 );
	}

	public function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! $this->isAvailable() ) {
			throw new RuntimeException( 'No authenticated encryption extension is available.' );
		}

		$key = $this->derivedKey();

		if ( function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true ) ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( false === $cipher ) {
				throw new RuntimeException( 'OpenSSL encryption failed.' );
			}

			$envelope = array(
				'v'    => self::VERSION,
				'alg'  => 'openssl-aes-256-gcm',
				'kid'  => $this->fingerprint(),
				'iv'   => base64_encode( $iv ),
				'tag'  => base64_encode( $tag ),
				'data' => base64_encode( $cipher ),
			);
		} else {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );

			$envelope = array(
				'v'    => self::VERSION,
				'alg'  => 'sodium-secretbox',
				'kid'  => $this->fingerprint(),
				'iv'   => base64_encode( $nonce ),
				'tag'  => '',
				'data' => base64_encode( $cipher ),
			);
		}

		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $envelope ) : json_encode( $envelope );
		if ( ! is_string( $json ) ) {
			throw new RuntimeException( 'Could not encode encrypted credential.' );
		}

		return $json;
	}

	/**
	 * Returns null when the envelope cannot be authenticated or the key changed.
	 */
	public function decrypt( string $payload ): ?string {
		if ( '' === $payload ) {
			return null;
		}

		$envelope = json_decode( $payload, true );
		if ( ! is_array( $envelope ) || (int) ( $envelope['v'] ?? 0 ) !== self::VERSION ) {
			return null;
		}

		if ( ( $envelope['kid'] ?? '' ) !== $this->fingerprint() ) {
			return null;
		}

		$alg  = (string) ( $envelope['alg'] ?? '' );
		$data = base64_decode( (string) ( $envelope['data'] ?? '' ), true );
		$iv   = base64_decode( (string) ( $envelope['iv'] ?? '' ), true );
		$tag  = base64_decode( (string) ( $envelope['tag'] ?? '' ), true );

		if ( false === $data || false === $iv ) {
			return null;
		}

		$key = $this->derivedKey();

		if ( 'openssl-aes-256-gcm' === $alg && function_exists( 'openssl_decrypt' ) ) {
			$plain = openssl_decrypt( $data, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag );
			return is_string( $plain ) ? $plain : null;
		}

		if ( 'sodium-secretbox' === $alg && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$plain = sodium_crypto_secretbox_open( $data, $iv, $key );
			return is_string( $plain ) ? $plain : null;
		}

		return null;
	}

	private function derivedKey(): string {
		return hash_hkdf( 'sha256', $this->secret(), 32, 'wac-api-key-v1' );
	}

	private function secret(): string {
		if ( defined( 'WAC_ENCRYPTION_KEY' ) && is_string( WAC_ENCRYPTION_KEY ) && '' !== WAC_ENCRYPTION_KEY ) {
			return WAC_ENCRYPTION_KEY;
		}

		$parts = array();

		if ( defined( 'AUTH_KEY' ) && is_string( AUTH_KEY ) ) {
			$parts[] = AUTH_KEY;
		}
		if ( defined( 'SECURE_AUTH_KEY' ) && is_string( SECURE_AUTH_KEY ) ) {
			$parts[] = SECURE_AUTH_KEY;
		}
		if ( function_exists( 'wp_salt' ) ) {
			$parts[] = (string) wp_salt( 'auth' );
		}

		$secret = implode( '|', array_filter( $parts ) );
		if ( '' === $secret ) {
			throw new RuntimeException( 'WordPress authentication salts are unavailable.' );
		}

		return $secret;
	}
}
