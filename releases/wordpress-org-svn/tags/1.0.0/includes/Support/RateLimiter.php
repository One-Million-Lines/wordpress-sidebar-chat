<?php
/**
 * Content-free per-user request counters and concurrency locks.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

namespace AIPostEditorChat\Support;

use WP_Error;

final class RateLimiter {
	public function acquire( int $user_id, int $post_id, array $settings ): string|WP_Error {
		$lock_key = 'aipec_lock_' . hash( 'sha256', $user_id . ':' . $post_id );
		if ( false !== get_transient( $lock_key ) ) {
			return new WP_Error(
				'aipec_request_in_progress',
				__( 'An AI request is already running for this post.', 'ai-post-editor-chat' ),
				array(
					'status'    => 409,
					'retryable' => true,
				)
			);
		}

		$minute_key   = 'aipec_min_' . hash( 'sha256', $user_id . ':' . gmdate( 'YmdHi' ) );
		$minute_count = (int) get_transient( $minute_key );
		if ( $minute_count >= (int) $settings['requests_per_minute'] ) {
			return new WP_Error(
				'aipec_rate_limit',
				__( 'You have reached the per-minute AI request limit. Try again shortly.', 'ai-post-editor-chat' ),
				array(
					'status'    => 429,
					'retryable' => true,
				)
			);
		}

		$daily_limit = (int) $settings['daily_request_limit'];
		$day_key     = 'aipec_day_' . hash( 'sha256', $user_id . ':' . gmdate( 'Ymd' ) );
		$day_count   = (int) get_transient( $day_key );
		if ( $daily_limit > 0 && $day_count >= $daily_limit ) {
			return new WP_Error(
				'aipec_daily_limit',
				__( 'You have reached today’s AI request limit.', 'ai-post-editor-chat' ),
				array(
					'status'    => 429,
					'retryable' => false,
				)
			);
		}
		$token_budget = (int) $settings['daily_token_budget'];
		if ( $token_budget > 0 && $this->daily_tokens( $user_id ) >= $token_budget ) {
			return new WP_Error(
				'aipec_daily_token_budget',
				__( 'You have reached today’s AI token budget.', 'ai-post-editor-chat' ),
				array(
					'status'    => 429,
					'retryable' => false,
				)
			);
		}

		set_transient( $minute_key, $minute_count + 1, 2 * MINUTE_IN_SECONDS );
		set_transient( $day_key, $day_count + 1, 2 * DAY_IN_SECONDS );
		set_transient( $lock_key, wp_generate_uuid4(), max( 30, (int) $settings['http_timeout'] + 10 ) );
		return $lock_key;
	}

	public function release( string $lock_key ): void {
		delete_transient( $lock_key );
	}

	/**
	 * Records provider-reported token usage without content.
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $tokens  Provider-reported token count.
	 */
	public function record_tokens( int $user_id, int $tokens ): void {
		$key = $this->token_key( $user_id );
		set_transient( $key, $this->daily_tokens( $user_id ) + max( 0, $tokens ), 2 * DAY_IN_SECONDS );
	}

	/**
	 * Returns today's provider-reported token count.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	private function daily_tokens( int $user_id ): int {
		return (int) get_transient( $this->token_key( $user_id ) );
	}

	/**
	 * Builds a content-free per-user daily token counter key.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	private function token_key( int $user_id ): string {
		return 'aipec_tokens_' . hash( 'sha256', $user_id . ':' . gmdate( 'Ymd' ) );
	}
}
