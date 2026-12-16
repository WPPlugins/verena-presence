<?php
/**
 * Removes the plugin's data, on every site of a network.
 *
 * @package Verena
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes one site's data.
 */
function verena_uninstall_site() {
	global $wpdb;
	delete_option( 'verena_settings' );
	delete_option( 'verena_secret_rejected' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'verena_used_' ) . '%',
			$wpdb->esc_like( 'verena_rate_' ) . '%',
			$wpdb->esc_like( '_transient_verena_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_verena_' ) . '%'
		)
	);
	wp_clear_scheduled_hook( 'verena_purge_used_tokens' );
}

if ( is_multisite() ) {
	$verena_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $verena_sites as $verena_site ) {
		switch_to_blog( $verena_site );
		verena_uninstall_site();
		restore_current_blog();
	}
} else {
	verena_uninstall_site();
}
delete_metadata( 'user', 0, 'verena_setup_dismissed', '', true );
