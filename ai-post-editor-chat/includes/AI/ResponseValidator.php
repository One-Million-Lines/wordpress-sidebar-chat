<?php
/**
 * Validates provider responses and sanitizes generated block markup.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\AI;

use AIPostEditorChat\Content\BlockSanitizer;
use WP_Error;

final class ResponseValidator {
	public function __construct( private readonly BlockSanitizer $sanitizer ) {}

	public function validate( array $result, array $snapshot, int $max_operations = 50 ): array|WP_Error {
		$required = array( 'schema_version', 'assistant_message', 'change_summary', 'change_title', 'new_title', 'edit_mode', 'full_content', 'operations', 'warnings' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $result ) ) {
				return $this->error( 'The provider response is missing a required field.' );
			}
		}
		if ( '1.0' !== $result['schema_version'] || ! is_bool( $result['change_title'] ) || ! is_array( $result['operations'] ) || ! is_array( $result['warnings'] ) ) {
			return $this->error( 'The provider response has invalid field types.' );
		}

		$mode = (string) $result['edit_mode'];
		if ( ! in_array( $mode, array( 'none', 'patch', 'replace_all' ), true ) ) {
			return $this->error( 'The provider returned an unknown edit mode.' );
		}
		$result['assistant_message'] = sanitize_textarea_field( (string) $result['assistant_message'] );
		$result['change_summary']    = sanitize_textarea_field( (string) $result['change_summary'] );
		$result['new_title']         = sanitize_text_field( (string) $result['new_title'] );
		$result['warnings']          = array_map( 'sanitize_text_field', array_slice( $result['warnings'], 0, 20 ) );

		if ( '' === $result['assistant_message'] ) {
			return $this->error( 'The provider did not return a visible assistant message.' );
		}
		if ( $result['change_title'] xor '' !== $result['new_title'] ) {
			return $this->error( 'The title proposal is inconsistent.' );
		}
		if ( count( $result['operations'] ) > $max_operations ) {
			return $this->error( 'The provider returned too many edit operations.' );
		}

		if ( 'none' === $mode && ( '' !== $result['full_content'] || array() !== $result['operations'] ) ) {
			return $this->error( 'A no-edit response contained body changes.' );
		}
		if ( 'replace_all' === $mode ) {
			if ( '' === $result['full_content'] || array() !== $result['operations'] ) {
				return $this->error( 'The full replacement proposal is inconsistent.' );
			}
			$result['full_content'] = $this->sanitizer->sanitize( (string) $result['full_content'] );
			if ( '' === $result['full_content'] ) {
				return $this->error( 'The full replacement contained unsafe or empty markup.' );
			}
		}

		if ( 'patch' === $mode ) {
			if ( '' !== $result['full_content'] || empty( $result['operations'] ) ) {
				return $this->error( 'The block patch proposal is inconsistent.' );
			}
			$valid_refs       = array_column( (array) $snapshot['blocks'], null, 'ref' );
			$targeted         = array();
			$clean_operations = array();
			foreach ( $result['operations'] as $operation ) {
				if ( ! is_array( $operation ) ) {
					return $this->error( 'An edit operation is malformed.' );
				}
				$type    = (string) ( $operation['type'] ?? '' );
				$ref     = (string) ( $operation['target_ref'] ?? '' );
				$content = (string) ( $operation['content'] ?? '' );
				if ( ! in_array( $type, array( 'replace_block', 'insert_before', 'insert_after', 'delete_block' ), true ) || ! isset( $valid_refs[ $ref ] ) ) {
					return $this->error( 'An edit operation has an unknown type or target.' );
				}
				if ( isset( $targeted[ $ref ] ) ) {
					return $this->error( 'Multiple operations target the same block.' );
				}
				$targeted[ $ref ] = true;
				if ( 'delete_block' === $type ) {
					if ( '' !== $content ) {
						return $this->error( 'A delete operation unexpectedly contained markup.' );
					}
				} else {
					$content = $this->sanitizer->sanitize( $content );
					if ( '' === $content ) {
						return $this->error( 'An edit operation contained unsafe or empty markup.' );
					}
				}
				$clean_operations[] = array(
					'type'       => $type,
					'target_ref' => $ref,
					'content'    => $content,
				);
			}
			$result['operations'] = $clean_operations;
		}

		return $result;
	}

	private function error( string $details ): WP_Error {
		return new WP_Error(
			'aipec_invalid_structured_response',
			__( 'The AI response could not be safely validated. No changes were applied.', 'ai-post-editor-chat' ),
			array(
				'status'    => 502,
				'retryable' => true,
				'reason'    => $details,
			)
		);
	}
}
