<?php
/**
 * Administrator settings and secret endpoints.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use AIPostEditorChat\Admin\SecretStore;
use AIPostEditorChat\Admin\SettingsRepository;
use AIPostEditorChat\AI\ProviderRegistry;
use AIPostEditorChat\Capabilities;
use RuntimeException;
use WP_Error;
use WP_REST_Request;

final class SettingsController {
	public function __construct( private readonly SettingsRepository $settings, private readonly SecretStore $secrets, private readonly ProviderRegistry $providers ) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/diagnostics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'diagnostics' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/settings/secrets',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'secrets' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/settings/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'test' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	public function permission(): bool|WP_Error {
		return current_user_can( 'manage_options' ) ? true : new WP_Error( 'aipec_forbidden', __( 'Only administrators can manage AI Editor settings.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function get(): array {
		return array(
			'settings' => $this->settings->all(),
			'secrets'  => array(
				'openai'    => $this->secrets->status( 'openai' ),
				'anthropic' => $this->secrets->status( 'anthropic' ),
			),
		);
	}

	public function diagnostics(): array {
		$settings = $this->settings->all();
		return array(
			'plugin'      => array(
				'version'         => AIPEC_VERSION,
				'database_schema' => AIPEC_DATABASE_SCHEMA_VERSION,
				'settings_schema' => AIPEC_SETTINGS_SCHEMA_VERSION,
			),
			'environment' => array(
				'wordpress' => get_bloginfo( 'version' ),
				'php'       => PHP_VERSION,
				'multisite' => is_multisite(),
			),
			'providers'   => array(
				'enabled'       => array_values( $settings['enabled_providers'] ),
				'default'       => $settings['default_provider'],
				'failover'      => (bool) $settings['failover_enabled'],
				'openai_key'    => $this->secrets->status( 'openai' )['configured'],
				'anthropic_key' => $this->secrets->status( 'anthropic' )['configured'],
			),
			'limits'      => array(
				'http_timeout'        => $settings['http_timeout'],
				'retry_count'         => $settings['retry_count'],
				'requests_per_minute' => $settings['requests_per_minute'],
				'body_characters'     => $settings['body_character_limit'],
				'max_blocks'          => $settings['max_top_level_blocks'],
			),
		);
	}

	public function update( WP_REST_Request $request ): array {
		$before = $this->settings->all();
		$after  = $this->settings->update( (array) $request->get_json_params() );
		if ( $before['allow_authors'] !== $after['allow_authors'] ) {
			Capabilities::install( (bool) $after['allow_authors'] );
		}
		return array( 'settings' => $after );
	}

	public function secrets( WP_REST_Request $request ): array|WP_Error {
		$provider = sanitize_key( (string) $request['provider'] );
		$action   = sanitize_key( (string) ( $request['action'] ?? 'set' ) );
		try {
			if ( 'delete' === $action ) {
				$this->secrets->delete( $provider );
			} else {
				$this->secrets->set( $provider, (string) $request['api_key'] );
			}
		} catch ( RuntimeException $exception ) {
			return new WP_Error( 'aipec_secret_error', $exception->getMessage(), array( 'status' => 400 ) );
		}
		return array( 'status' => $this->secrets->status( $provider ) );
	}

	public function test( WP_REST_Request $request ): array|WP_Error {
		$provider_id = sanitize_key( (string) $request['provider'] );
		try {
			$provider = $this->providers->get( $provider_id );
			$key      = $this->secrets->get( $provider_id );
		} catch ( RuntimeException | \InvalidArgumentException $exception ) {
			return new WP_Error( 'aipec_provider_not_configured', $exception->getMessage(), array( 'status' => 400 ) );
		}
		if ( '' === $key ) {
			return new WP_Error( 'aipec_provider_not_configured', __( 'Save an API key before testing the provider.', 'ai-post-editor-chat' ), array( 'status' => 400 ) );
		}
		return $provider->test_connection(
			array(
				'api_key' => $key,
				'timeout' => 30,
			)
		);
	}
}
