<?php
/**
 * Shared fixed-host provider transport helpers.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use WP_Error;

abstract class AbstractProvider implements ProviderInterface {
	protected function request( string $url, array $arguments ): array|WP_Error {
		$allowed_hosts = array( 'api.openai.com', 'api.anthropic.com' );
		$host          = wp_parse_url( $url, PHP_URL_HOST );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! in_array( $host, $allowed_hosts, true ) ) {
			return new WP_Error(
				'aipec_invalid_provider_endpoint',
				__( 'The AI provider endpoint is not permitted.', 'ai-post-editor-chat' ),
				array(
					'status'    => 500,
					'retryable' => false,
				)
			);
		}

		$arguments['timeout']             = max( 15, min( 180, (int) ( $arguments['timeout'] ?? 90 ) ) );
		$arguments['limit_response_size'] = max( 1 * MB_IN_BYTES, min( 8 * MB_IN_BYTES, (int) ( $arguments['limit_response_size'] ?? 2 * MB_IN_BYTES ) ) );
		$arguments['reject_unsafe_urls']  = true;
		$response                         = wp_remote_request( $url, $arguments );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'aipec_provider_network_error',
				__( 'The AI provider could not be reached. Try again.', 'ai-post-editor-chat' ),
				array(
					'status'         => 502,
					'retryable'      => true,
					'provider_error' => $response->get_error_code(),
				)
			);
		}

		$status  = wp_remote_retrieve_response_code( $response );
		$body    = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $body, true );
		if ( $status < 200 || $status >= 300 ) {
			return $this->http_error( $status, is_array( $decoded ) ? $decoded : array(), wp_remote_retrieve_headers( $response ) );
		}
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'aipec_invalid_provider_response',
				__( 'The AI provider returned an unreadable response.', 'ai-post-editor-chat' ),
				array(
					'status'    => 502,
					'retryable' => true,
				)
			);
		}
		return $decoded;
	}

	protected function http_error( int $status, array $body, mixed $headers ): WP_Error {
		$retryable = 429 === $status || in_array( $status, array( 500, 502, 503, 504 ), true );
		$code      = match ( $status ) {
			401, 403 => 'aipec_provider_authentication_failed',
			429      => 'aipec_provider_rate_limited',
			default  => $retryable ? 'aipec_provider_unavailable' : 'aipec_provider_rejected_request',
		};
		$message = match ( $code ) {
			'aipec_provider_authentication_failed' => __( 'The AI provider rejected its API key. Ask an administrator to check the configuration.', 'ai-post-editor-chat' ),
			'aipec_provider_rate_limited'           => __( 'The AI provider is temporarily rate limited. Try again shortly.', 'ai-post-editor-chat' ),
			'aipec_provider_unavailable'            => __( 'The AI provider is temporarily unavailable. Try again.', 'ai-post-editor-chat' ),
			default                                 => __( 'The AI provider rejected this request. Check the configured model and limits.', 'ai-post-editor-chat' ),
		};
		$provider_code = sanitize_key( (string) ( $body['error']['code'] ?? $body['error']['type'] ?? '' ) );
		$retry_after   = is_object( $headers ) && method_exists( $headers, 'offsetGet' ) ? absint( $headers->offsetGet( 'retry-after' ) ) : 0;
		return new WP_Error(
			$code,
			$message,
			array(
				'status'              => $status,
				'retryable'           => $retryable,
				'provider_code'       => $provider_code,
				'retry_after_seconds' => $retry_after,
			)
		);
	}

	protected function decode_structured_text( string $text ): array|WP_Error {
		$decoded = json_decode( trim( $text ), true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'aipec_invalid_structured_response',
				__( 'The AI provider did not return the required structured response.', 'ai-post-editor-chat' ),
				array(
					'status'    => 502,
					'retryable' => true,
				)
			);
		}
		return $decoded;
	}
}
