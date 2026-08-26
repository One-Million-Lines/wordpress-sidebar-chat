<?php
/**
 * Anthropic Messages API adapter.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use WP_Error;

final class AnthropicProvider extends AbstractProvider {
	private const MESSAGES_URL = 'https://api.anthropic.com/v1/messages';
	private const MODELS_URL   = 'https://api.anthropic.com/v1/models';

	public function id(): string {
		return 'anthropic';
	}

	public function test_connection( array $config ): array|WP_Error {
		$result = $this->list_models( $config );
		return is_wp_error( $result ) ? $result : array(
			'success'      => true,
			'models_found' => count( $result ),
		);
	}

	public function list_models( array $config ): array|WP_Error {
		$result = $this->request(
			self::MODELS_URL . '?limit=100',
			array(
				'method'  => 'GET',
				'headers' => $this->headers( $config ),
				'timeout' => (int) ( $config['timeout'] ?? 30 ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$models = array();
		foreach ( (array) ( $result['data'] ?? array() ) as $model ) {
			$id = sanitize_text_field( (string) ( $model['id'] ?? '' ) );
			if ( $this->supports_structured_output( $id ) ) {
				$models[] = array(
					'id'   => $id,
					'name' => sanitize_text_field( (string) ( $model['display_name'] ?? $id ) ),
				);
			}
		}
		return $models;
	}

	public function supports_structured_output( string $model ): bool {
		return (bool) preg_match( '/^claude-(?:sonnet-4-5|opus-4-1|opus-4-5|haiku-4-5|sonnet-4|opus-4)/', $model );
	}

	public function supports_image_generation( string $model ): bool {
		return false;
	}

	public function generate( array $request, array $config ): array|WP_Error {
		$body     = array(
			'model'         => (string) $config['model'],
			'max_tokens'    => (int) $config['max_output_tokens'],
			'system'        => (string) $request['system'],
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => (string) $request['input'],
				),
			),
			'output_config' => array(
				'format' => array(
					'type'   => 'json_schema',
					'schema' => ResponseSchema::get(),
				),
			),
		);
		$response = $this->request(
			self::MESSAGES_URL,
			array(
				'method'  => 'POST',
				'headers' => $this->headers( $config ),
				'body'    => wp_json_encode( $body ),
				'timeout' => (int) $config['timeout'],
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$stop_reason = (string) ( $response['stop_reason'] ?? '' );
		if ( 'refusal' === $stop_reason ) {
			return new WP_Error(
				'aipec_provider_refusal',
				__( 'The AI provider declined this request. No changes were proposed.', 'ai-post-editor-chat' ),
				array(
					'status'    => 422,
					'retryable' => false,
				)
			);
		}
		if ( 'max_tokens' === $stop_reason ) {
			return new WP_Error(
				'aipec_output_incomplete',
				__( 'The AI response reached its output limit before completing the edit proposal.', 'ai-post-editor-chat' ),
				array(
					'status'    => 502,
					'retryable' => true,
				)
			);
		}
		$text = '';
		foreach ( (array) ( $response['content'] ?? array() ) as $content ) {
			if ( 'text' === ( $content['type'] ?? '' ) ) {
				$text .= (string) ( $content['text'] ?? '' );
			}
		}
		$result = $this->decode_structured_text( $text );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$input  = absint( $response['usage']['input_tokens'] ?? 0 );
		$output = absint( $response['usage']['output_tokens'] ?? 0 );
		return array(
			'result'      => $result,
			'usage'       => array(
				'input_tokens'  => $input,
				'output_tokens' => $output,
				'total_tokens'  => $input + $output,
			),
			'provider_id' => sanitize_text_field( (string) ( $response['id'] ?? '' ) ),
		);
	}

	public function generate_image( string $prompt, array $config ): array|WP_Error {
		return new WP_Error(
			'aipec_image_generation_unavailable',
			__( 'This AI provider is not configured for image generation.', 'ai-post-editor-chat' ),
			array(
				'status'    => 400,
				'retryable' => false,
			)
		);
	}

	private function headers( array $config ): array {
		return array(
			'x-api-key'         => (string) $config['api_key'],
			'anthropic-version' => '2023-06-01',
			'content-type'      => 'application/json',
		);
	}
}
