<?php
/**
 * Sanitizes only newly generated Gutenberg markup.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Content;

final class BlockSanitizer {
	public function sanitize( string $markup ): string {
		if ( preg_match( '/<\?(?:php|=)|<\s*(?:script|style|object|embed)\b|on[a-z]+\s*=|(?:javascript|vbscript|data)\s*:/i', $markup ) ) {
			return '';
		}
		if ( preg_match( '/\[[a-zA-Z][^\]]*\]/', $markup ) ) {
			return '';
		}

		$allowed = wp_kses_allowed_html( 'post' );
		unset( $allowed['iframe'], $allowed['object'], $allowed['embed'], $allowed['style'], $allowed['script'], $allowed['svg'] );
		return wp_kses( $markup, $allowed );
	}
}
