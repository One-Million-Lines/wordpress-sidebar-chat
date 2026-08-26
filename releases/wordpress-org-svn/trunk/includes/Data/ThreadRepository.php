<?php
/**
 * Private per-user thread persistence.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Data;

use AIPostEditorChat\Admin\SettingsRepository;

final class ThreadRepository {
	public function __construct( private readonly SettingsRepository $settings ) {}

	public function create( int $post_id, int $user_id, string $first_prompt = '' ): int {
		global $wpdb;
		$now       = gmdate( 'Y-m-d H:i:s' );
		$retention = (int) $this->settings->get( 'history_retention_days', 30 );
		$expires   = $retention > 0 ? gmdate( 'Y-m-d H:i:s', time() + ( $retention * DAY_IN_SECONDS ) ) : null;
		if ( 0 === $retention ) {
			// Session-only threads get a short safety window for editor reloads.
			$expires = gmdate( 'Y-m-d H:i:s', time() + ( 12 * HOUR_IN_SECONDS ) );
		}
		$title = wp_trim_words( sanitize_text_field( $first_prompt ), 10, '…' );
		if ( '' === $title ) {
			$title = __( 'New chat', 'ai-post-editor-chat' );
		}

		$wpdb->insert(
			$wpdb->prefix . 'aipec_threads',
			array(
				'post_id'    => $post_id,
				'user_id'    => $user_id,
				'title'      => $title,
				'created_at' => $now,
				'updated_at' => $now,
				'expires_at' => $expires,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	public function owned( int $thread_id, int $user_id ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . 'aipec_threads';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', $table, $thread_id, $user_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	public function list_for_post( int $post_id, int $user_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aipec_threads';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, post_id, title, created_at, updated_at FROM %i WHERE post_id = %d AND user_id = %d ORDER BY updated_at DESC LIMIT 100', $table, $post_id, $user_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	public function touch( int $thread_id ): void {
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'aipec_threads', array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $thread_id ), array( '%s' ), array( '%d' ) );
	}

	public function delete_owned( int $thread_id, int $user_id ): bool {
		global $wpdb;
		if ( ! $this->owned( $thread_id, $user_id ) ) {
			return false;
		}
		$wpdb->delete( $wpdb->prefix . 'aipec_messages', array( 'thread_id' => $thread_id ), array( '%d' ) );
		return false !== $wpdb->delete( $wpdb->prefix . 'aipec_threads', array( 'id' => $thread_id ), array( '%d' ) );
	}

	public function cleanup_expired( int $batch = 500 ): int {
		global $wpdb;
		$threads  = $wpdb->prefix . 'aipec_threads';
		$messages = $wpdb->prefix . 'aipec_messages';
		$ids      = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE expires_at IS NOT NULL AND expires_at < %s LIMIT %d', $threads, gmdate( 'Y-m-d H:i:s' ), $batch ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$ids          = array_map( 'absint', $ids );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$message_args = array_merge( array( $messages ), $ids );
		$thread_args  = array_merge( array( $threads ), $ids );
		// The placeholder list is generated locally from validated integer IDs.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE thread_id IN ({$placeholders})", ...$message_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", ...$thread_args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
