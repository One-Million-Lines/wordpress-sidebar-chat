<?php
/**
 * Explicit, OpenAI-only image generation and media-library insertion endpoint.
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

final class ImageController {
	public function __construct( private readonly SettingsRepository $settings, private readonly SecretStore $secrets, private readonly ProviderRegistry $providers ) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/images',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'generate' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'post_id'   => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 1,
					),
					'prompt'    => array(
						'required' => true,
						'type'     => 'string',
					),
					'post_body' => array(
						'required' => false,
						'type'     => 'string',
						'default'  => '',
					),
				),
			)
		);
	}

	public function permission( WP_REST_Request $request ): bool|WP_Error {
		$post_id = absint( $request['post_id'] );
		return current_user_can( Capabilities::USE_ASSISTANT ) && current_user_can( 'edit_post', $post_id ) && current_user_can( 'upload_files' )
			? true
			: new WP_Error( 'aipec_forbidden', __( 'You cannot generate an image for this post.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function generate( WP_REST_Request $request ): array|WP_Error {
		$settings  = $this->settings->all();
		$prompt    = trim( (string) $request['prompt'] );
		$post_id   = absint( $request['post_id'] );
		$post_body = trim( (string) $request['post_body'] );
		if ( empty( $settings['image_generation_enabled'] ) || 'openai' !== $settings['image_provider'] ) {
			return new WP_Error( 'aipec_image_generation_disabled', __( 'Image generation is not enabled by an administrator.', 'ai-post-editor-chat' ), array( 'status' => 403 ) );
		}
		if ( '' === $prompt || mb_strlen( $prompt ) > (int) $settings['prompt_character_limit'] ) {
			return new WP_Error( 'aipec_invalid_image_prompt', __( 'Enter a shorter, non-empty image prompt.', 'ai-post-editor-chat' ), array( 'status' => 400 ) );
		}

		try {
			$provider = $this->providers->get( 'openai' );
			$api_key  = $this->secrets->get( 'openai' );
		} catch ( RuntimeException | \InvalidArgumentException $exception ) {
			return new WP_Error( 'aipec_image_provider_not_configured', __( 'OpenAI image generation is not configured.', 'ai-post-editor-chat' ), array( 'status' => 400 ) );
		}
		if ( '' === $api_key || ! $provider->supports_image_generation( (string) $settings['image_model'] ) ) {
			return new WP_Error( 'aipec_image_provider_not_configured', __( 'The configured OpenAI image model is unavailable.', 'ai-post-editor-chat' ), array( 'status' => 400 ) );
		}

		$image = $provider->generate_image(
			$prompt,
			array(
				'api_key'       => $api_key,
				'image_model'   => $settings['image_model'],
				'image_size'    => $settings['image_size'],
				'image_quality' => $settings['image_quality'],
				'timeout'       => $settings['http_timeout'],
				'post_body'     => $post_body,
			)
		);
		if ( is_wp_error( $image ) ) {
			return $image;
		}

		return $this->create_attachment( (string) $image['bytes'], $prompt, $post_body, $post_id );
	}

	private function create_attachment( string $bytes, string $prompt, string $post_body, int $post_id ): array|WP_Error {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$title    = $this->image_title( $prompt, $post_body );
		$filename = $this->image_filename( $title );
		$upload   = wp_upload_bits( $filename, null, $bytes );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['url'] ) ) {
			return new WP_Error( 'aipec_image_upload_failed', __( 'The generated image could not be stored in the media library.', 'ai-post-editor-chat' ), array( 'status' => 500 ) );
		}

		$image_info = wp_get_image_editor( $upload['file'] );
		if ( is_wp_error( $image_info ) ) {
			wp_delete_file( $upload['file'] );
			return new WP_Error( 'aipec_image_invalid', __( 'The AI provider returned an invalid image.', 'ai-post-editor-chat' ), array( 'status' => 502 ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'guid'           => $upload['url'],
				'post_mime_type' => 'image/png',
				'post_title'     => $title,
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $upload['file'] );
			return $attachment_id;
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		wp_update_attachment_metadata( $attachment_id, $metadata );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $title );

		return array(
			'attachment_id' => $attachment_id,
			'url'           => esc_url_raw( $upload['url'] ),
			'alt'           => $title,
		);
	}

	private function image_title( string $prompt, string $post_body ): string {
		$text = trim( $prompt . ' ' . $post_body );
		$text = wp_strip_all_tags( strip_shortcodes( $text ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) );
		$text = preg_replace( '/\s+/', ' ', $text ) ?? '';
		$text = trim( sanitize_text_field( $text ) );

		if ( '' === $text ) {
			return __( 'AI generated image', 'ai-post-editor-chat' );
		}

		return wp_trim_words( $text, 12, '' );
	}

	private function image_filename( string $title ): string {
		$slug = sanitize_title( $title );
		if ( '' === $slug ) {
			$slug = 'ai-generated-image';
		}

		return sprintf(
			'%s-%s-%s.png',
			$slug,
			gmdate( 'Ymd-His' ),
			strtolower( wp_generate_password( 4, false, false ) )
		);
	}
}
