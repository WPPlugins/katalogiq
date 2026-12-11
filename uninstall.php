<?php
/**
 * Uninstall: removes options, transients, scheduled events and plugin post meta.
 * Imported images stay in the media library and in product galleries.
 *
 * @package Katalogiq
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$katalogiq_options = array(
	'katalogiq_settings',
	'katalogiq_token',
	'katalogiq_site_id',
	'katalogiq_workspace_name',
	'katalogiq_auth_error',
	'katalogiq_sync_queue',
	'katalogiq_sync_notice',
	'katalogiq_import_offset',
);
foreach ( $katalogiq_options as $katalogiq_option ) {
	delete_option( $katalogiq_option );
}

delete_transient( 'katalogiq_site_info' );

wp_clear_scheduled_hook( 'katalogiq_import_approved' );
wp_clear_scheduled_hook( 'katalogiq_process_sync_queue' );
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'katalogiq_process_sync_queue', array(), 'katalogiq' );
}

global $wpdb;

// Per-user transients (connect state, notices, bulk selections). No API exists to list them.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_katalogiq_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_katalogiq_' ) . '%'
	)
);

// Link meta on products. The attachment key meta (_katalogiq_image_key) is kept with the media.
foreach ( array( '_katalogiq_product_id', '_katalogiq_synced_at', '_katalogiq_sync_error', '_katalogiq_images', '_katalogiq_featured_set', '_katalogiq_review_count' ) as $katalogiq_meta_key ) {
	delete_post_meta_by_key( $katalogiq_meta_key );
}
