<?php
/**
 * Removes everything the plugin stored when it is deleted.
 *
 * @package BounceLayer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin's options and transients for the current site.
 */
function bouncelayer_uninstall_site() {
	global $wpdb;

	foreach ( array( 'bouncelayer_settings', 'bouncelayer_api_key', 'bouncelayer_stats', 'bouncelayer_notice' ) as $option ) {
		delete_option( $option );
	}

	// Cached results and rate-limit counters have per-address names, so they are removed by prefix.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_bouncelayer_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bouncelayer_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $bouncelayer_site_id ) {
		switch_to_blog( $bouncelayer_site_id );
		bouncelayer_uninstall_site();
		restore_current_blog();
	}
} else {
	bouncelayer_uninstall_site();
}
