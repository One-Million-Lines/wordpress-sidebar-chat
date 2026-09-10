<?php
/**
 * Whole-body replacement policy.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Content;

final class EditPolicy {
	/**
	 * Determines whether a whole-body replacement matches the current intent.
	 *
	 * @param string $command  Current user command.
	 * @param array  $snapshot Validated editor snapshot.
	 */
	public function allows_replace_all( string $command, array $snapshot ): bool {
		$content = trim( (string) ( $snapshot['serialized_content'] ?? '' ) );
		if ( '' === $content || '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' === $content ) {
			return true;
		}

		return 1 === preg_match(
			'/\b(?:rewrite|replace|recreate|generate|create|draft)\b.{0,60}\b(?:entire|whole|complete|full|all|post|article|body|draft)\b|\b(?:entire|whole|complete|full)\b.{0,40}\b(?:rewrite|replacement|post|article|body|draft)\b/iu',
			$command
		);
	}
}
