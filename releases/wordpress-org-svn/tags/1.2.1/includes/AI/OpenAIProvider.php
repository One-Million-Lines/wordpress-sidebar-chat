<?php
/**
 * OpenAI Responses API adapter.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use WP_Error;

final class OpenAIProvider extends AbstractProvider {
	private const RESPONSES_URL = 'https://api.openai.com/v1/responses';
	private const MODELS_URL    = 'https://api.openai.com/v1/models';
	private const IMAGES_URL    = 'https://api.openai.com/v1/images/generations';

	public function id(): string {
		return 'openai';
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
			self::MODELS_URL,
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
					'name' => $id,
				);
			}
		}
		usort( $models, static fn( array $a, array $b ): int => strcmp( $a['id'], $b['id'] ) );
		return $models;
	}

	public function supports_structured_output( string $model ): bool {
		return (bool) preg_match( '/^(?:gpt-4o|gpt-4\.1|gpt-5|o3|o4)/', $model );
	}

	public function supports_image_generation( string $model ): bool {
		return (bool) preg_match( '/^gpt-image-(?:1|1\.5|1-mini|2)$/', $model );
	}

	public function generate( array $request, array $config ): array|WP_Error {
		$body     = array(
			'model'             => (string) $config['model'],
			'instructions'      => (string) $request['system'],
			'input'             => array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type' => 'input_text',
							'text' => (string) $request['input'],
						),
					),
				),
			),
			'text'              => array(
				'format' => array(
					'type'   => 'json_schema',
					'name'   => 'wordpress_editor_response',
					'strict' => true,
					'schema' => ResponseSchema::get(),
				),
			),
			'store'             => false,
			'max_output_tokens' => (int) $config['max_output_tokens'],
			'safety_identifier' => (string) $config['safety_identifier'],
		);
		$response = $this->request(
			self::RESPONSES_URL,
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

		if ( 'incomplete' === ( $response['status'] ?? '' ) ) {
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
		foreach ( (array) ( $response['output'] ?? array() ) as $item ) {
			foreach ( (array) ( $item['content'] ?? array() ) as $content ) {
				if ( 'refusal' === ( $content['type'] ?? '' ) ) {
					return new WP_Error(
						'aipec_provider_refusal',
						__( 'The AI provider declined this request. No changes were proposed.', 'ai-post-editor-chat' ),
						array(
							'status'    => 422,
							'retryable' => false,
						)
					);
				}
				if ( 'output_text' === ( $content['type'] ?? '' ) ) {
					$text .= (string) ( $content['text'] ?? '' );
				}
			}
		}
		$result = $this->decode_structured_text( $text );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return array(
			'result'      => $result,
			'usage'       => array(
				'input_tokens'  => absint( $response['usage']['input_tokens'] ?? 0 ),
				'output_tokens' => absint( $response['usage']['output_tokens'] ?? 0 ),
				'total_tokens'  => absint( $response['usage']['total_tokens'] ?? 0 ),
			),
			'provider_id' => sanitize_text_field( (string) ( $response['id'] ?? '' ) ),
		);
	}

	public function generate_image( string $prompt, array $config ): array|WP_Error {
		$model = sanitize_text_field( (string) ( $config['image_model'] ?? '' ) );
		if ( ! $this->supports_image_generation( $model ) ) {
			return new WP_Error(
				'aipec_image_model_unsupported',
				__( 'The configured OpenAI image model is not supported.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}

		$post_body     = trim( (string) ( $config['post_body'] ?? '' ) );
		$final_prompt  = $prompt;
		if ( '' !== $post_body ) {
			$final_prompt = "Post context (for reference only, do not reproduce verbatim):\n" . $post_body . "\n\nImage request: " . $prompt;
		}

		$response = $this->request(
			self::IMAGES_URL,
			array(
				'method'              => 'POST',
				'headers'             => $this->headers( $config ),
				'body'                => wp_json_encode(
					array(
						'model'         => $model,
						'prompt'        => $final_prompt,
						'n'             => 1,
						'size'          => (string) $config['image_size'],
						'quality'       => (string) $config['image_quality'],
						'output_format' => 'png',
					)
				),
				'timeout'             => (int) $config['timeout'],
				'limit_response_size' => 8 * MB_IN_BYTES,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$encoded = (string) ( $response['data'][0]['b64_json'] ?? '' );
		$bytes   = base64_decode( $encoded, true );
		if ( false === $bytes || '' === $bytes || strlen( $bytes ) > 8 * MB_IN_BYTES ) {
			return new WP_Error(
				'aipec_image_response_invalid',
				__( 'The AI provider did not return a valid image.', 'ai-post-editor-chat' ),
				array(
					'status'    => 502,
					'retryable' => true,
				)
			);
		}

		return array(
			'bytes' => $bytes,
			'mime'  => 'image/png',
		);
	}

	private function headers( array $config ): array {
		return array(
			'Authorization' => 'Bearer ' . (string) $config['api_key'],
			'Content-Type'  => 'application/json',
		);
	}
}
