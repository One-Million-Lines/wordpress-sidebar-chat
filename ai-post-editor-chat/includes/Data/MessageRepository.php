<?php
/**
 * Visible chat message persistence.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Data;

final class MessageRepository {
	public function add( int $thread_id, string $role, string $message, array $meta = array() ): int {
		global $wpdb;
		$roles = array( 'user', 'assistant', 'system_event' );
		if ( ! in_array( $role, $roles, true ) ) {
			return 0;
		}
		$wpdb->insert(
			$wpdb->prefix . 'aipec_messages',
			array(
				'thread_id'     => $thread_id,
				'role'          => $role,
				'message'       => $message,
				'edit_summary'  => isset( $meta['edit_summary'] ) ? wp_json_encode( $meta['edit_summary'] ) : null,
				'edit_status'   => sanitize_key( (string) ( $meta['edit_status'] ?? 'none' ) ),
				'provider'      => isset( $meta['provider'] ) ? sanitize_key( (string) $meta['provider'] ) : null,
				'model'         => isset( $meta['model'] ) ? sanitize_text_field( (string) $meta['model'] ) : null,
				'input_tokens'  => isset( $meta['input_tokens'] ) ? absint( $meta['input_tokens'] ) : null,
				'output_tokens' => isset( $meta['output_tokens'] ) ? absint( $meta['output_tokens'] ) : null,
				'latency_ms'    => isset( $meta['latency_ms'] ) ? absint( $meta['latency_ms'] ) : null,
				'request_id'    => isset( $meta['request_id'] ) ? sanitize_text_field( (string) $meta['request_id'] ) : null,
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	public function recent( int $thread_id, int $limit = 10 ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aipec_messages';
		$limit = max( 0, min( 30, $limit ) );
		if ( 0 === $limit ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT role, message FROM %i WHERE thread_id = %d AND role IN ('user','assistant') ORDER BY id DESC LIMIT %d", $table, $thread_id, $limit ), ARRAY_A );
		return array_reverse( is_array( $rows ) ? $rows : array() );
	}

	public function all_for_thread( int $thread_id ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aipec_messages';
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, role, message, edit_summary, edit_status, provider, model, input_tokens, output_tokens, latency_ms, created_at FROM %i WHERE thread_id = %d ORDER BY id ASC LIMIT 500', $table, $thread_id ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	public function update_status( int $message_id, int $thread_id, string $status ): bool {
		global $wpdb;
		$allowed = array( 'proposed', 'applied', 'discarded', 'failed' );
		if ( ! in_array( $status, $allowed, true ) ) {
			return false;
		}

		return false !== $wpdb->update(
			$wpdb->prefix . 'aipec_messages',
			array( 'edit_status' => $status ),
			array(
				'id'        => $message_id,
				'thread_id' => $thread_id,
			),
			array( '%s' ),
			array( '%d', '%d' )
		);
	}
}
