<?php
/**
 * API key storage with wp-config.php constant precedence.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Admin;

use AIPostEditorChat\Support\Crypto;
use RuntimeException;

final class SecretStore {
	public const OPTION = 'aipec_secrets';

	private const CONSTANTS = array(
		'openai'    => 'AIPEC_OPENAI_API_KEY',
		'anthropic' => 'AIPEC_ANTHROPIC_API_KEY',
	);

	public function __construct( private readonly Crypto $crypto = new Crypto() ) {}

	public function get( string $provider ): string {
		$this->assert_provider( $provider );
		$constant = self::CONSTANTS[ $provider ];
		if ( defined( $constant ) ) {
			return trim( (string) constant( $constant ) );
		}

		$all = get_option( self::OPTION, array() );
		if ( ! is_array( $all ) || empty( $all[ $provider ]['encrypted'] ) ) {
			return '';
		}
		return $this->crypto->decrypt( (array) $all[ $provider ]['encrypted'] );
	}

	public function status( string $provider ): array {
		$this->assert_provider( $provider );
		$constant = self::CONSTANTS[ $provider ];
		if ( defined( $constant ) ) {
			$key = trim( (string) constant( $constant ) );
			return array(
				'configured' => '' !== $key,
				'source'     => 'constant',
				'lastFour'   => '' !== $key ? substr( $key, -4 ) : '',
			);
		}

		$all  = get_option( self::OPTION, array() );
		$data = is_array( $all ) ? (array) ( $all[ $provider ] ?? array() ) : array();
		return array(
			'configured' => ! empty( $data['encrypted'] ),
			'source'     => ! empty( $data['encrypted'] ) ? 'database' : 'none',
			'lastFour'   => sanitize_text_field( (string) ( $data['last_four'] ?? '' ) ),
		);
	}

	public function set( string $provider, string $key ): void {
		$this->assert_provider( $provider );
		if ( defined( self::CONSTANTS[ $provider ] ) ) {
			throw new RuntimeException( 'This provider is configured by wp-config.php and cannot be replaced here.' );
		}
		$key = trim( $key );
		if ( strlen( $key ) < 10 || strlen( $key ) > 500 ) {
			throw new RuntimeException( 'The API key length is invalid.' );
		}

		$all              = get_option( self::OPTION, array() );
		$all              = is_array( $all ) ? $all : array();
		$all[ $provider ] = array(
			'encrypted'  => $this->crypto->encrypt( $key ),
			'last_four'  => substr( $key, -4 ),
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		update_option( self::OPTION, $all, false );
	}

	public function delete( string $provider ): void {
		$this->assert_provider( $provider );
		if ( defined( self::CONSTANTS[ $provider ] ) ) {
			throw new RuntimeException( 'Remove the API key constant from wp-config.php to disable it.' );
		}
		$all = get_option( self::OPTION, array() );
		if ( is_array( $all ) ) {
			unset( $all[ $provider ] );
			update_option( self::OPTION, $all, false );
		}
		delete_transient( 'aipec_models_' . $provider );
	}

	private function assert_provider( string $provider ): void {
		if ( ! isset( self::CONSTANTS[ $provider ] ) ) {
			throw new RuntimeException( 'Unknown provider.' );
		}
	}
}
