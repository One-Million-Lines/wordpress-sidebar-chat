<?php
/**
 * Content-free usage aggregation endpoint.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use WP_Error;
use WP_REST_Request;

final class UsageController {
	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/usage',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'usage' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/data/history',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_history' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'confirmation' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'DELETE ALL AI CHAT HISTORY' ),
					),
				),
			)
		);
	}

	public function permission(): bool|WP_Error {
		return current_user_can( 'manage_options' ) ? true : new WP_Error( 'aipec_forbidden', __( 'Only administrators can access site-wide AI usage.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function usage(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'aipec_messages';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT provider, model, COUNT(*) AS requests, COALESCE(SUM(input_tokens),0) AS input_tokens, COALESCE(SUM(output_tokens),0) AS output_tokens, COALESCE(AVG(latency_ms),0) AS average_latency_ms FROM %i WHERE role = 'assistant' GROUP BY provider, model ORDER BY requests DESC", $table ), ARRAY_A );
		return array( 'usage' => is_array( $rows ) ? $rows : array() );
	}

	public function delete_history( WP_REST_Request $request ): array {
		global $wpdb;
		if ( 'DELETE ALL AI CHAT HISTORY' !== $request['confirmation'] ) {
			return array( 'deleted' => false );
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'aipec_messages' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $wpdb->prefix . 'aipec_threads' ) );
		return array( 'deleted' => true );
	}
}
