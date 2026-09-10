<?php
/**
 * Explicit provider/model routing and bounded retry behavior.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use WP_Error;

final class ProviderRouter {
	public function __construct( private readonly ProviderRegistry $registry ) {}

	public function generate( string $provider_id, array $request, array $config ): array|WP_Error {
		try {
			$provider = $this->registry->get( $provider_id );
		} catch ( \InvalidArgumentException ) {
			return new WP_Error(
				'aipec_unknown_provider',
				__( 'The configured AI provider is unavailable.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}
		if ( ! $provider->supports_structured_output( (string) $config['model'] ) && empty( $config['allow_custom_model'] ) ) {
			return new WP_Error(
				'aipec_unsupported_model',
				__( 'The selected model is not marked as compatible with structured editing responses.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}

		$retries = max( 0, min( 2, (int) ( $config['retry_count'] ?? 1 ) ) );
		for ( $attempt = 0; $attempt <= $retries; $attempt++ ) {
			$result = $provider->generate( $request, $config );
			if ( ! is_wp_error( $result ) || ! (bool) ( $result->get_error_data()['retryable'] ?? false ) || $attempt === $retries ) {
				return $result;
			}
			usleep( random_int( 150000, 450000 ) * ( 2 ** $attempt ) );
		}
		return new WP_Error( 'aipec_provider_unavailable', __( 'The AI provider is unavailable.', 'ai-post-editor-chat' ) );
	}
}
