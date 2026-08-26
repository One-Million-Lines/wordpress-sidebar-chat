<?php
/**
 * Compatible provider model discovery.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use AIPostEditorChat\Admin\SecretStore;
use AIPostEditorChat\AI\ProviderRegistry;
use AIPostEditorChat\Capabilities;
use RuntimeException;
use WP_Error;
use WP_REST_Request;

final class ModelController {
	public function __construct( private readonly ProviderRegistry $providers, private readonly SecretStore $secrets ) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/models/(?P<provider>openai|anthropic)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'models' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	public function permission(): bool|WP_Error {
		return current_user_can( Capabilities::USE_ASSISTANT ) ? true : new WP_Error( 'aipec_forbidden', __( 'You cannot access AI provider models.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function models( WP_REST_Request $request ): array|WP_Error {
		$id = sanitize_key( (string) $request['provider'] );
		try {
			$key      = $this->secrets->get( $id );
			$provider = $this->providers->get( $id );
		} catch ( RuntimeException | \InvalidArgumentException $exception ) {
			return new WP_Error( 'aipec_provider_not_configured', $exception->getMessage(), array( 'status' => 400 ) );
		}
		if ( '' === $key ) {
			return new WP_Error( 'aipec_provider_not_configured', __( 'This provider does not have an API key.', 'ai-post-editor-chat' ), array( 'status' => 400 ) );
		}
		$cache_key = 'aipec_models_' . $id . '_' . substr( hash( 'sha256', $key ), 0, 12 );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached && ! $request->get_param( 'refresh' ) ) {
			return array(
				'models' => $cached,
				'cached' => true,
			);
		}
		$models = $provider->list_models(
			array(
				'api_key' => $key,
				'timeout' => 30,
			)
		);
		if ( is_wp_error( $models ) ) {
			return $models;
		}
		set_transient( $cache_key, $models, 12 * HOUR_IN_SECONDS );
		return array(
			'models' => $models,
			'cached' => false,
		);
	}
}
