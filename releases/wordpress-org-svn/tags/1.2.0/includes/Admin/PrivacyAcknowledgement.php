<?php
/**
 * Per-user acknowledgement of the configured data transfer policy.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Admin;

final class PrivacyAcknowledgement {
	private const USER_META = 'aipec_privacy_acknowledgement';

	public function version( array $settings ): string {
		$privacy_configuration = array(
			'enabled_providers'     => array_values( (array) $settings['enabled_providers'] ),
			'provider_privacy_urls' => (array) $settings['provider_privacy_urls'],
			'failover_enabled'      => (bool) $settings['failover_enabled'],
			'failover_provider'     => (string) $settings['failover_provider'],
			'history_limit'         => (int) $settings['history_message_limit'],
		);

		return substr( hash( 'sha256', (string) wp_json_encode( $privacy_configuration ) ), 0, 20 );
	}

	public function acknowledged( int $user_id, array $settings ): bool {
		if ( empty( $settings['require_privacy_acknowledgement'] ) ) {
			return true;
		}

		return hash_equals( $this->version( $settings ), (string) get_user_meta( $user_id, self::USER_META, true ) );
	}

	public function acknowledge( int $user_id, array $settings ): bool {
		return false !== update_user_meta( $user_id, self::USER_META, $this->version( $settings ) );
	}
}
