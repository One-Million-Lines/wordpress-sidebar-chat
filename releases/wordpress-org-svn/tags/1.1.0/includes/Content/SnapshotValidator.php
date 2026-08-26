<?php
/**
 * Validates browser-provided current editor snapshots.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Content;

use WP_Error;

final class SnapshotValidator {
	public function validate( array $snapshot, array $limits ): array|WP_Error {
		$title   = (string) ( $snapshot['title'] ?? '' );
		$content = (string) ( $snapshot['serialized_content'] ?? '' );
		$blocks  = (array) ( $snapshot['blocks'] ?? array() );
		$hash    = strtolower( (string) ( $snapshot['snapshot_hash'] ?? '' ) );

		if ( mb_strlen( $content ) > (int) $limits['body_character_limit'] ) {
			return new WP_Error(
				'aipec_request_too_large',
				__( 'The complete post is too large for the configured limit. Nothing was sent to an AI provider.', 'ai-post-editor-chat' ),
				array(
					'status'    => 413,
					'retryable' => false,
				)
			);
		}
		if ( count( $blocks ) > (int) $limits['max_top_level_blocks'] ) {
			return new WP_Error(
				'aipec_too_many_blocks',
				__( 'The post contains more top-level blocks than the configured limit.', 'ai-post-editor-chat' ),
				array(
					'status'    => 413,
					'retryable' => false,
				)
			);
		}

		$expected = hash( 'sha256', $title . "\n" . $content );
		if ( ! hash_equals( $expected, $hash ) ) {
			return new WP_Error(
				'aipec_snapshot_hash_invalid',
				__( 'The editor snapshot could not be verified. Please try again.', 'ai-post-editor-chat' ),
				array(
					'status'    => 400,
					'retryable' => true,
				)
			);
		}

		$refs              = array();
		$normalized_blocks = array();
		foreach ( $blocks as $block ) {
			$ref = sanitize_key( (string) ( $block['ref'] ?? '' ) );
			if ( ! preg_match( '/^b\d{3,4}$/', $ref ) || isset( $refs[ $ref ] ) ) {
				return new WP_Error(
					'aipec_invalid_block_refs',
					__( 'The editor block map is invalid. Please try again.', 'ai-post-editor-chat' ),
					array(
						'status'    => 400,
						'retryable' => true,
					)
				);
			}
			$refs[ $ref ]        = true;
			$normalized_blocks[] = array(
				'ref'        => $ref,
				'name'       => sanitize_text_field( (string) ( $block['name'] ?? '' ) ),
				'serialized' => (string) ( $block['serialized'] ?? '' ),
			);
		}

		return array(
			'title'              => $title,
			'serialized_content' => $content,
			'blocks'             => $normalized_blocks,
			'selection'          => $this->selection( (array) ( $snapshot['selection'] ?? array() ) ),
			'snapshot_hash'      => $expected,
		);
	}

	private function selection( array $selection ): array {
		return array(
			'present'    => ! empty( $selection['present'] ),
			'parent_ref' => sanitize_key( (string) ( $selection['parent_ref'] ?? '' ) ),
			'block_name' => sanitize_text_field( (string) ( $selection['block_name'] ?? '' ) ),
			'serialized' => (string) ( $selection['serialized'] ?? '' ),
		);
	}
}
