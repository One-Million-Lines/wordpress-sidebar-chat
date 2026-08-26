<?php
/**
 * Metadata-only optional logging.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Support;

final class Logger {
	public function __construct( private readonly bool $enabled ) {}

	public function error( string $code, array $metadata = array() ): void {
		if ( ! $this->enabled || ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}
		$allowed = array_intersect_key( $metadata, array_flip( array( 'request_id', 'provider', 'model', 'status', 'latency_ms' ) ) );
		error_log( '[AIPEC] ' . sanitize_key( $code ) . ' ' . wp_json_encode( $allowed ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}
