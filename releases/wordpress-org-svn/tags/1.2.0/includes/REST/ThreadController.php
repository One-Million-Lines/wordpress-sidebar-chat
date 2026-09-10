<?php
/**
 * Private chat thread endpoints.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\REST;

use AIPostEditorChat\Capabilities;
use AIPostEditorChat\Data\MessageRepository;
use AIPostEditorChat\Data\ThreadRepository;
use WP_Error;
use WP_REST_Request;

final class ThreadController {
	public function __construct( private readonly ThreadRepository $threads, private readonly MessageRepository $messages ) {}

	public function register_routes(): void {
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/threads',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'post_permission' ),
					'args'                => array(
						'post_id' => array(
							'required' => true,
							'type'     => 'integer',
							'minimum'  => 1,
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'post_permission' ),
					'args'                => array(
						'post_id' => array(
							'required' => true,
							'type'     => 'integer',
							'minimum'  => 1,
						),
					),
				),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/threads/(?P<id>\d+)/messages',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'messages' ),
				'permission_callback' => array( $this, 'thread_permission' ),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/threads/(?P<id>\d+)/messages/(?P<message_id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'message_status' ),
				'permission_callback' => array( $this, 'thread_permission' ),
				'args'                => array(
					'status' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'applied', 'discarded', 'failed' ),
					),
				),
			)
		);
		register_rest_route(
			'ai-post-editor-chat/v1',
			'/threads/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => array( $this, 'thread_permission' ),
			)
		);
	}

	public function post_permission( WP_REST_Request $request ): bool|WP_Error {
		$post_id = absint( $request['post_id'] );
		return current_user_can( Capabilities::USE_ASSISTANT ) && current_user_can( 'edit_post', $post_id )
			? true
			: new WP_Error( 'aipec_forbidden', __( 'You cannot access AI chat for this post.', 'ai-post-editor-chat' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function thread_permission( WP_REST_Request $request ): bool|WP_Error {
		$thread = $this->threads->owned( absint( $request['id'] ), get_current_user_id() );
		return $thread && current_user_can( Capabilities::USE_ASSISTANT ) && current_user_can( 'edit_post', (int) $thread['post_id'] )
			? true
			: new WP_Error( 'aipec_thread_not_found', __( 'That private chat thread is unavailable.', 'ai-post-editor-chat' ), array( 'status' => 404 ) );
	}

	public function index( WP_REST_Request $request ): array {
		return $this->threads->list_for_post( absint( $request['post_id'] ), get_current_user_id() );
	}

	public function create( WP_REST_Request $request ): array {
		$id = $this->threads->create( absint( $request['post_id'] ), get_current_user_id() );
		return array( 'id' => $id );
	}

	public function messages( WP_REST_Request $request ): array {
		return $this->messages->all_for_thread( absint( $request['id'] ) );
	}

	public function delete( WP_REST_Request $request ): array {
		return array( 'deleted' => $this->threads->delete_owned( absint( $request['id'] ), get_current_user_id() ) );
	}

	public function message_status( WP_REST_Request $request ): array {
		$status = sanitize_key( (string) $request['status'] );
		return array(
			'updated' => $this->messages->update_status( absint( $request['message_id'] ), absint( $request['id'] ), $status ),
			'status'  => $status,
		);
	}
}
