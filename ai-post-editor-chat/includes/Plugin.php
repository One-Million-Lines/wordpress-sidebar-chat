<?php
/**
 * Main plugin composition root.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat;

use AIPostEditorChat\Admin\SecretStore;
use AIPostEditorChat\Admin\PrivacyAcknowledgement;
use AIPostEditorChat\Admin\SettingsPage;
use AIPostEditorChat\Admin\SettingsRepository;
use AIPostEditorChat\AI\AnthropicProvider;
use AIPostEditorChat\AI\OpenAIProvider;
use AIPostEditorChat\AI\PromptBuilder;
use AIPostEditorChat\AI\ProviderRegistry;
use AIPostEditorChat\AI\ProviderRouter;
use AIPostEditorChat\AI\ResponseValidator;
use AIPostEditorChat\Content\BlockSanitizer;
use AIPostEditorChat\Content\SnapshotValidator;
use AIPostEditorChat\Data\MessageRepository;
use AIPostEditorChat\Data\Migration;
use AIPostEditorChat\Data\ThreadRepository;
use AIPostEditorChat\REST\ChatController;
use AIPostEditorChat\REST\ImageController;
use AIPostEditorChat\REST\ModelController;
use AIPostEditorChat\REST\PrivacyController;
use AIPostEditorChat\REST\SettingsController;
use AIPostEditorChat\REST\ThreadController;
use AIPostEditorChat\REST\UsageController;
use AIPostEditorChat\Support\RateLimiter;

final class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Validated plugin settings.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Registered provider adapters.
	 *
	 * @var ProviderRegistry
	 */
	private ProviderRegistry $providers;

	public static function instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {}

	public function boot(): void {
		$this->settings  = new SettingsRepository();
		$this->providers = new ProviderRegistry();
		$this->providers->register( new OpenAIProvider() );
		$this->providers->register( new AnthropicProvider() );
		$this->providers = apply_filters( 'aipec_provider_registry', $this->providers );

		if ( AIPEC_DATABASE_SCHEMA_VERSION !== get_option( 'aipec_database_schema_version' ) ) {
			Migration::run();
		}
		$this->settings->install_defaults();

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( Activation::CLEANUP_HOOK, array( $this, 'cleanup' ) );

		$settings_page = new SettingsPage();
		add_action( 'admin_menu', array( $settings_page, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $settings_page, 'enqueue' ) );
	}

	public function load_textdomain(): void {
		load_plugin_textdomain( 'ai-post-editor-chat', false, dirname( plugin_basename( AIPEC_FILE ) ) . '/languages' );
	}

	public function enqueue_editor_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, array( 'post', 'page' ), true ) || ! $screen->is_block_editor() || ! current_user_can( Capabilities::USE_ASSISTANT ) ) {
			return;
		}
		$post_type = get_post_type_object( $screen->post_type );
		if ( ! $post_type || ! $post_type->show_in_rest || ! post_type_supports( $screen->post_type, 'editor' ) ) {
			return;
		}

		$asset_file  = AIPEC_PATH . 'build/editor/index.asset.php';
		$script_file = AIPEC_PATH . 'build/editor/index.js';
		if ( ! is_readable( $asset_file ) || ! is_readable( $script_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'aipec-editor', AIPEC_URL . 'build/editor/index.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'aipec-editor', AIPEC_URL . ( is_rtl() ? 'build/style-editor-rtl.css' : 'build/style-editor.css' ), array( 'wp-components' ), $asset['version'] );
		wp_add_inline_script(
			'aipec-editor',
			'window.aipecEditorConfig = ' . wp_json_encode(
				array(
					'restPath'      => '/ai-post-editor-chat/v1',
					'settings'      => $this->settings->public_editor_settings(),
					'settingsUrl'    => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=ai-post-editor-chat' ) : '',
					'privacyNotice' => __( 'The current post title, body, your prompt, and recent AI chat messages will be sent to the configured AI provider. Do not use the assistant for content you are not permitted to share.', 'ai-post-editor-chat' ),
				)
			),
			'before'
		);
		wp_set_script_translations( 'aipec-editor', 'ai-post-editor-chat', AIPEC_PATH . 'languages' );
	}

	public function register_rest_routes(): void {
		$secrets  = new SecretStore();
		$threads  = new ThreadRepository( $this->settings );
		$messages = new MessageRepository();
		$privacy  = new PrivacyAcknowledgement();
		( new ChatController( $this->settings, $secrets, $threads, $messages, new SnapshotValidator(), new PromptBuilder(), new ProviderRouter( $this->providers ), new ResponseValidator( new BlockSanitizer() ), new RateLimiter(), $privacy ) )->register_routes();
		( new ImageController( $this->settings, $secrets, $this->providers ) )->register_routes();
		( new ThreadController( $threads, $messages ) )->register_routes();
		( new PrivacyController( $this->settings, $privacy ) )->register_routes();
		( new SettingsController( $this->settings, $secrets, $this->providers ) )->register_routes();
		( new ModelController( $this->providers, $secrets ) )->register_routes();
		( new UsageController() )->register_routes();
	}

	public function cleanup(): void {
		( new ThreadRepository( $this->settings ) )->cleanup_expired();
	}
}
