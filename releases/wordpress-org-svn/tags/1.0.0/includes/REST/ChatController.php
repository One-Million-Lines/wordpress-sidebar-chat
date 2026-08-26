<?php
/**
 * Chat request coordinator.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use AIPostEditorChat\Admin\SecretStore;
use AIPostEditorChat\Admin\SettingsRepository;
use AIPostEditorChat\Admin\PrivacyAcknowledgement;
use AIPostEditorChat\AI\PromptBuilder;
use AIPostEditorChat\AI\ProviderRouter;
use AIPostEditorChat\AI\ResponseValidator;
use AIPostEditorChat\Capabilities;
use AIPostEditorChat\Content\EditPolicy;
use AIPostEditorChat\Content\SnapshotValidator;
use AIPostEditorChat\Data\MessageRepository;
use AIPostEditorChat\Data\ThreadRepository;
use AIPostEditorChat\Support\Logger;
use AIPostEditorChat\Support\RateLimiter;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class ChatController {
	public function __construct(
		private readonly SettingsRepository $settings,
		private readonly SecretStore $secrets,
		private readonly ThreadRepository $threads,
		private readonly MessageRepository $messages,
		private readonly SnapshotValidator $snapshots,
		private readonly PromptBuilder $prompts,
		private readonly ProviderRouter $router,
		private readonly ResponseValidator $responses,
		private readonly RateLimiter $limiter,
		private readonly PrivacyAcknowledgement $privacy
	) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'post_id'   => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 1,
					),
					'post_type' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'post', 'page' ),
					),
					'command'   => array(
						'required' => true,
						'type'     => 'string',
					),
					'snapshot'  => array(
						'required' => true,
						'type'     => 'object',
					),
				),
			)
		);
	}

	public function permission( WP_REST_Request $request ): bool|WP_Error {
		$post_id = absint( $request['post_id'] );
		if ( ! current_user_can( Capabilities::USE_ASSISTANT ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'aipec_forbidden', __( 'You do not have permission to use AI editing for this post.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	public function chat( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = $this->settings->all();
		$post_id  = absint( $request['post_id'] );
		$user_id  = get_current_user_id();
		if ( ! $this->privacy->acknowledged( $user_id, $settings ) ) {
			return new WP_Error(
				'aipec_privacy_acknowledgement_required',
				__( 'Review and accept the AI data transfer notice before sending this post.', 'ai-post-editor-chat' ),
				array(
					'status'    => 412,
					'retryable' => false,
				)
			);
		}
		$post     = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) || $post->post_type !== $request['post_type'] || ! post_type_supports( $post->post_type, 'editor' ) ) {
			return new WP_Error(
				'aipec_unsupported_post',
				__( 'This editor or post type is not supported.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}

		$command = trim( (string) $request['command'] );
		if ( '' === $command || mb_strlen( $command ) > (int) $settings['prompt_character_limit'] ) {
			return new WP_Error(
				'aipec_invalid_command',
				__( 'Enter a shorter, non-empty request.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}
		$snapshot = $this->snapshots->validate( (array) $request['snapshot'], $settings );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$provider = $this->select_provider( sanitize_key( (string) $request->get_param( 'provider' ) ), $settings );
		$model    = $this->select_model( $provider, sanitize_text_field( (string) $request->get_param( 'model' ) ), $settings );
		if ( ! in_array( $provider, $settings['enabled_providers'], true ) ) {
			return new WP_Error(
				'aipec_provider_not_configured',
				__( 'No enabled AI provider is configured for this request.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}
		try {
			$api_key = $this->secrets->get( $provider );
		} catch ( RuntimeException ) {
			$api_key = '';
		}
		if ( '' === $api_key ) {
			return new WP_Error(
				'aipec_provider_not_configured',
				__( 'The selected AI provider does not have an API key.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => false,
				)
			);
		}

		$lock = $this->limiter->acquire( $user_id, $post_id, $settings );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$request_id = wp_generate_uuid4();
		$started    = microtime( true );
		try {
			$thread_id = absint( $request->get_param( 'thread_id' ) );
			if ( $thread_id > 0 ) {
				$thread = $this->threads->owned( $thread_id, $user_id );
				if ( ! $thread || (int) $thread['post_id'] !== $post_id ) {
					return new WP_Error(
						'aipec_thread_not_found',
						__( 'That private chat thread is unavailable.', 'ai-post-editor-chat' ),
						array(
							'status'    => 404,
							'retryable' => false,
						)
					);
				}
			} else {
				$thread_id = $this->threads->create( $post_id, $user_id, $command );
			}

			$history    = $this->messages->recent( $thread_id, (int) $settings['history_message_limit'] );
			$normalized = array(
				'schema_version' => '1.0',
				'request_id'     => $request_id,
				'thread'         => array(
					'id'       => $thread_id,
					'messages' => array_map(
						static fn( array $message ): array => array(
							'role' => $message['role'],
							'text' => $message['message'],
						),
						$history
					),
				),
				'command'        => $command,
				'post'           => array_merge(
					$snapshot,
					array(
						'id'        => $post_id,
						'type'      => $post->post_type,
						'status'    => $post->post_status,
						'locale'    => get_user_locale(),
						'direction' => is_rtl() ? 'rtl' : 'ltr',
					)
				),
			);
			$this->messages->add( $thread_id, 'user', $command );
			$ai_request = array(
				'system' => $this->prompts->system_instruction( (string) $settings['global_instruction'] ),
				'input'  => $this->prompts->input( $normalized ),
			);
			$config     = array(
				'api_key'           => $api_key,
				'model'             => $model,
				'max_output_tokens' => (int) $settings['max_output_tokens'][ $provider ],
				'timeout'           => (int) $settings['http_timeout'],
				'retry_count'       => (int) $settings['retry_count'],
				'safety_identifier' => hash_hmac( 'sha256', (string) $user_id, wp_salt( 'nonce' ) ),
			);
			$generated  = $this->router->generate( $provider, $ai_request, $config );
			if ( is_wp_error( $generated ) && $this->may_fail_over( $generated, $provider, $settings ) ) {
				$secondary = (string) $settings['failover_provider'];
				try {
					$secondary_key = $this->secrets->get( $secondary );
				} catch ( RuntimeException ) {
					$secondary_key = '';
				}
				if ( '' !== $secondary_key ) {
					$provider                    = $secondary;
					$model                       = (string) ( $settings['provider_models'][ $secondary ] ?? '' );
					$config['api_key']           = $secondary_key;
					$config['model']             = $model;
					$config['max_output_tokens'] = (int) $settings['max_output_tokens'][ $secondary ];
					$generated                   = $this->router->generate( $secondary, $ai_request, $config );
				}
			}
			if ( is_wp_error( $generated ) ) {
				( new Logger( (bool) $settings['debug_logging'] ) )->error(
					$generated->get_error_code(),
					array(
						'request_id' => $request_id,
						'provider'   => $provider,
						'model'      => $model,
						'latency_ms' => (int) ( ( microtime( true ) - $started ) * 1000 ),
					)
				);
				return $generated;
			}
			$validated = $this->responses->validate( (array) $generated['result'], $snapshot, (int) $settings['max_operations'] );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			if ( 'replace_all' === $validated['edit_mode'] && ! ( new EditPolicy() )->allows_replace_all( $command, $snapshot ) ) {
				return new WP_Error(
					'aipec_replace_all_not_allowed',
					__( 'The AI proposed replacing the whole post for a focused request. No changes were made.', 'ai-post-editor-chat' ),
					array(
						'status'    => 422,
						'retryable' => true,
					)
				);
			}
			$latency = (int) round( ( microtime( true ) - $started ) * 1000 );
			$usage   = (array) ( $generated['usage'] ?? array() );
			$this->limiter->record_tokens( $user_id, (int) ( $usage['total_tokens'] ?? 0 ) );
			$stored_usage = ! empty( $settings['store_usage_metrics'] ) ? $usage : array();
			$message_id = $this->messages->add(
				$thread_id,
				'assistant',
				$validated['assistant_message'],
				array(
					'edit_summary'  => $validated,
					'edit_status'   => 'none' === $validated['edit_mode'] && ! $validated['change_title'] ? 'none' : 'proposed',
					'provider'      => $provider,
					'model'         => $model,
					'input_tokens'  => $stored_usage['input_tokens'] ?? null,
					'output_tokens' => $stored_usage['output_tokens'] ?? null,
					'latency_ms'    => $latency,
					'request_id'    => $request_id,
				)
			);
			$this->threads->touch( $thread_id );
			return new WP_REST_Response(
				array(
					'request_id'    => $request_id,
					'thread_id'     => $thread_id,
					'message_id'    => $message_id,
					'provider'      => $provider,
					'model'         => $model,
					'result'        => $validated,
					'usage'         => $usage,
					'timing_ms'     => $latency,
					'snapshot_hash' => $snapshot['snapshot_hash'],
				)
			);
		} finally {
			$this->limiter->release( $lock );
		}
	}

	private function select_provider( string $requested, array $settings ): string {
		if ( $settings['allow_provider_switch'] && in_array( $requested, $settings['enabled_providers'], true ) ) {
			return $requested;
		}
		return (string) $settings['default_provider'];
	}

	private function select_model( string $provider, string $requested, array $settings ): string {
		if ( $settings['allow_model_switch'] && '' !== $requested ) {
			return $requested;
		}
		return (string) ( $settings['provider_models'][ $provider ] ?? '' );
	}

	/**
	 * Allows configured failover only for transient provider failures.
	 *
	 * @param WP_Error $error    Original provider error.
	 * @param string   $provider Original provider ID.
	 * @param array    $settings Validated plugin settings.
	 */
	private function may_fail_over( WP_Error $error, string $provider, array $settings ): bool {
		return ! empty( $settings['failover_enabled'] )
			&& ! empty( $settings['failover_provider'] )
			&& $provider !== $settings['failover_provider']
			&& in_array( $settings['failover_provider'], $settings['enabled_providers'], true )
			&& ! empty( $error->get_error_data()['retryable'] );
	}
}
