<?php
/**
 * Database migrations.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Data;

final class Migration {
	public static function run(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$threads  = $wpdb->prefix . 'aipec_threads';
		$messages = $wpdb->prefix . 'aipec_messages';

		$sql_threads = "CREATE TABLE {$threads} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			title varchar(190) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			expires_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY post_user_updated (post_id,user_id,updated_at),
			KEY expires_at (expires_at)
		) {$charset};";

		$sql_messages = "CREATE TABLE {$messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			thread_id bigint(20) unsigned NOT NULL,
			role varchar(16) NOT NULL,
			message longtext NOT NULL,
			edit_summary longtext DEFAULT NULL,
			edit_status varchar(16) NOT NULL DEFAULT 'none',
			provider varchar(32) DEFAULT NULL,
			model varchar(190) DEFAULT NULL,
			input_tokens bigint(20) unsigned DEFAULT NULL,
			output_tokens bigint(20) unsigned DEFAULT NULL,
			latency_ms int(10) unsigned DEFAULT NULL,
			request_id char(36) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_created (thread_id,created_at),
			UNIQUE KEY request_id (request_id)
		) {$charset};";

		dbDelta( $sql_threads );
		dbDelta( $sql_messages );
		update_option( 'aipec_database_schema_version', AIPEC_DATABASE_SCHEMA_VERSION, false );
	}
}
