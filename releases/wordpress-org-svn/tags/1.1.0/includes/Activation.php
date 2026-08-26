<?php
/**
 * Plugin lifecycle hooks.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat;

use AIPostEditorChat\Admin\SettingsRepository;
use AIPostEditorChat\Data\Migration;

final class Activation {
	public const CLEANUP_HOOK = 'aipec_daily_cleanup';

	public static function activate(): void {
		Migration::run();
		$settings = new SettingsRepository();
		$settings->install_defaults();
		Capabilities::install( (bool) $settings->get( 'allow_authors', false ) );

		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CLEANUP_HOOK );
	}
}
