<?php
/**
 * Plugin Name:       AI Post Editor Chat
 * Plugin URI:        https://wordpress.org/plugins/ai-post-editor-chat/
 * Description:       Obsolete and unmaintained. Use MCP solutions directly from your AI agent instead.
 * Version:           1.2.1
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            AI Post Editor Chat Contributors
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-post-editor-chat
 * Domain Path:       /languages
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AIPEC_VERSION', '1.2.1' );
define( 'AIPEC_SETTINGS_SCHEMA_VERSION', '1.0.0' );
define( 'AIPEC_DATABASE_SCHEMA_VERSION', '1.0.0' );
define( 'AIPEC_FILE', __FILE__ );
define( 'AIPEC_PATH', plugin_dir_path( __FILE__ ) );
define( 'AIPEC_URL', plugin_dir_url( __FILE__ ) );

$aipec_autoload = AIPEC_PATH . 'vendor/autoload.php';
if ( is_readable( $aipec_autoload ) ) {
	require_once $aipec_autoload;
} else {
	spl_autoload_register(
		static function ( string $class_name ): void {
			$prefix = 'AIPostEditorChat\\';
			if ( ! str_starts_with( $class_name, $prefix ) ) {
				return;
			}

			$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
			$file     = AIPEC_PATH . 'includes/' . $relative . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( AIPostEditorChat\Activation::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( AIPostEditorChat\Activation::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		AIPostEditorChat\Plugin::instance()->boot();
	}
);
