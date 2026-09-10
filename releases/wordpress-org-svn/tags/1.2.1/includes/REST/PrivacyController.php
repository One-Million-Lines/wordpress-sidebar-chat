<?php
/**
 * Editor privacy acknowledgement endpoint.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use AIPostEditorChat\Admin\PrivacyAcknowledgement;
use AIPostEditorChat\Admin\SettingsRepository;
use AIPostEditorChat\Capabilities;
use WP_Error;

final class PrivacyController {
	public function __construct( private readonly SettingsRepository $settings, private readonly PrivacyAcknowledgement $acknowledgement ) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/privacy/acknowledgement',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'accept' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
	}

	public function permission(): bool|WP_Error {
		return current_user_can( Capabilities::USE_ASSISTANT )
			? true
			: new WP_Error( 'aipec_forbidden', __( 'You cannot acknowledge AI data transfer for this account.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function get(): array {
		$settings = $this->settings->all();
		return array(
			'required'     => (bool) $settings['require_privacy_acknowledgement'],
			'acknowledged' => $this->acknowledgement->acknowledged( get_current_user_id(), $settings ),
			'version'      => $this->acknowledgement->version( $settings ),
			'providers'    => $this->providers( $settings ),
		);
	}

	public function accept(): array {
		$settings = $this->settings->all();
		$this->acknowledgement->acknowledge( get_current_user_id(), $settings );
		return $this->get();
	}

	private function providers( array $settings ): array {
		$result = array();
		foreach ( (array) $settings['enabled_providers'] as $provider ) {
			$result[] = array(
				'id'          => $provider,
				'label'       => 'openai' === $provider ? 'OpenAI' : 'Anthropic',
				'privacy_url' => (string) ( $settings['provider_privacy_urls'][ $provider ] ?? '' ),
			);
		}
		return $result;
	}
}
