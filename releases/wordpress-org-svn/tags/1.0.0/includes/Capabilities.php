<?php
/**
 * Role and capability management.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat;

final class Capabilities {
	public const USE_ASSISTANT = 'use_ai_post_editor_chat';

	public static function install( bool $allow_authors = false ): void {
		$roles = array( 'administrator', 'editor' );
		if ( $allow_authors ) {
			$roles[] = 'author';
		}

		foreach ( $roles as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->add_cap( self::USE_ASSISTANT );
			}
		}

		if ( ! $allow_authors ) {
			$author = get_role( 'author' );
			if ( $author ) {
				$author->remove_cap( self::USE_ASSISTANT );
			}
		}
	}

	public static function remove(): void {
		foreach ( array( 'administrator', 'editor', 'author' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				$role->remove_cap( self::USE_ASSISTANT );
			}
		}
	}
}
