<?php
/**
 * Optional complete data removal.
 *
 * @package AIPostEditorChat
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$aipec_settings = get_option( 'aipec_settings', array() );
if ( empty( $aipec_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aipec_messages" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aipec_threads" );
delete_option( 'aipec_settings' );
delete_option( 'aipec_secrets' );
delete_option( 'aipec_database_schema_version' );

foreach ( array( 'administrator', 'editor', 'author' ) as $aipec_role_name ) {
	$aipec_role = get_role( $aipec_role_name );
	if ( $aipec_role ) {
		$aipec_role->remove_cap( 'use_ai_post_editor_chat' );
	}
}
