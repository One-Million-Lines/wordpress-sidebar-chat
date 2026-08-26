<?php
/**
 * React settings screen host.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Admin;

final class SettingsPage {
	/**
	 * WordPress admin page hook suffix.
	 *
	 * @var string
	 */
	private string $hook = '';

	public function register(): void {
		$this->hook = (string) add_options_page(
			__( 'AI Post Editor', 'ai-post-editor-chat' ),
			__( 'AI Post Editor', 'ai-post-editor-chat' ),
			'manage_options',
			'ai-post-editor-chat',
			array( $this, 'render' )
		);
	}

	public function enqueue( string $hook ): void {
		if ( $hook !== $this->hook ) {
			return;
		}
		$asset_file  = AIPEC_PATH . 'build/settings/index.asset.php';
		$script_file = AIPEC_PATH . 'build/settings/index.js';
		if ( ! is_readable( $asset_file ) || ! is_readable( $script_file ) ) {
			return;
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'aipec-settings', AIPEC_URL . 'build/settings/index.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'aipec-settings', AIPEC_URL . ( is_rtl() ? 'build/style-settings-rtl.css' : 'build/style-settings.css' ), array( 'wp-components' ), $asset['version'] );
		wp_set_script_translations( 'aipec-settings', 'ai-post-editor-chat', AIPEC_PATH . 'languages' );
	}

	public function render(): void {
		echo '<div class="wrap"><div id="aipec-settings-root"><p>' . esc_html__( 'Loading AI Post Editor settings…', 'ai-post-editor-chat' ) . '</p></div></div>';
	}
}
