<?php
/**
 * Lightweight unit-test bootstrap for pure validation services.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( private string $code, private string $message = '', private mixed $data = null ) {}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data(): mixed { return $this->data; }
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
}
if ( ! function_exists( '__' ) ) {
	function __( string $value ): string { return $value; }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $value ): string { return trim( strip_tags( $value ) ); }
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $value ): string { return trim( strip_tags( $value ) ); }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $value ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ) ?: ''; }
}
if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	function wp_kses_allowed_html(): array { return array( 'p' => array(), 'strong' => array(), 'a' => array( 'href' => true ) ); }
}
if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( string $value ): string { return preg_replace( '#<(script|style|object|embed)[^>]*>.*?</\1>#is', '', $value ) ?: ''; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( mixed $value, int $flags = 0 ): string|false { return json_encode( $value, $flags ); }
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( int $user_id, string $key ): mixed {
		return $GLOBALS['aipec_test_user_meta'][ $user_id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( int $user_id, string $key, mixed $value ): bool {
		$GLOBALS['aipec_test_user_meta'][ $user_id ][ $key ] = $value;
		return true;
	}
}
