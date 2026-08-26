<?php
/**
 * Versioned authenticated encryption for database-stored API keys.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Support;

use RuntimeException;

final class Crypto {
	private const VERSION = 1;
	private const CONTEXT = 'aipec-secret-store-v1';

	public function available(): bool {
		return function_exists( 'sodium_crypto_secretbox' ) || function_exists( 'openssl_encrypt' );
	}

	public function encrypt( string $plaintext ): array {
		if ( '' === $plaintext ) {
			throw new RuntimeException( 'Cannot encrypt an empty value.' );
		}

		$key = $this->key();
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce      = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$ciphertext = sodium_crypto_secretbox( $plaintext, $nonce, $key );
			return array(
				'version'    => self::VERSION,
				'algorithm'  => 'secretbox',
				'nonce'      => base64_encode( $nonce ),
				'ciphertext' => base64_encode( $ciphertext ),
			);
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$nonce      = random_bytes( 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
			if ( false === $ciphertext ) {
				throw new RuntimeException( 'Encryption failed.' );
			}
			return array(
				'version'    => self::VERSION,
				'algorithm'  => 'aes-256-gcm',
				'nonce'      => base64_encode( $nonce ),
				'tag'        => base64_encode( $tag ),
				'ciphertext' => base64_encode( $ciphertext ),
			);
		}

		throw new RuntimeException( 'No supported encryption extension is available. Use a wp-config.php API key constant.' );
	}

	public function decrypt( array $payload ): string {
		if ( self::VERSION !== (int) ( $payload['version'] ?? 0 ) ) {
			throw new RuntimeException( 'Unsupported encrypted secret version.' );
		}

		$key        = $this->key();
		$nonce      = base64_decode( (string) ( $payload['nonce'] ?? '' ), true );
		$ciphertext = base64_decode( (string) ( $payload['ciphertext'] ?? '' ), true );
		if ( false === $nonce || false === $ciphertext ) {
			throw new RuntimeException( 'Encrypted secret is malformed.' );
		}

		if ( 'secretbox' === ( $payload['algorithm'] ?? '' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$value = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
		} elseif ( 'aes-256-gcm' === ( $payload['algorithm'] ?? '' ) && function_exists( 'openssl_decrypt' ) ) {
			$tag   = base64_decode( (string) ( $payload['tag'] ?? '' ), true );
			$value = false === $tag ? false : openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag );
		} else {
			throw new RuntimeException( 'Required decryption extension is unavailable.' );
		}

		if ( false === $value ) {
			throw new RuntimeException( 'Encrypted secret could not be authenticated.' );
		}
		return $value;
	}

	private function key(): string {
		$material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|' . self::CONTEXT;
		return hash( 'sha256', $material, true );
	}
}
