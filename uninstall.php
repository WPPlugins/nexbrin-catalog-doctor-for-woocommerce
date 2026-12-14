<?php
/**
 * Uninstall cleanup. Does not contact Catalog Doctor Cloud.
 *
 * @package CatalogDoctor
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete Catalog Doctor options and transients for the current site.
 *
 * @since 0.1.0
 * @return void
 */
function catalog_doctor_delete_site_data() {
	$hooks = array(
		'catalog_doctor_cloud_job_collect',
		'catalog_doctor_local_scan',
	);

	foreach ( $hooks as $hook ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, array(), 'catalog-doctor' );
		}
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	delete_option( 'catalog_doctor_settings' );
	delete_option( 'catalog_doctor_connection' );
	delete_option( 'catalog_doctor_last_local_scan' );
	delete_option( 'catalog_doctor_site_uuid' );
	delete_option( 'catalog_doctor_mock_saas' );
	delete_option( 'catalog_doctor_cloud_job' );
	delete_option( 'catalog_doctor_hmac_nonces' );
	delete_option( 'catalog_doctor_cloud_collect_hits' );
	delete_option( 'catalog_doctor_db_version' );
	delete_option( 'catalog_doctor_local_scan_job' );
	delete_option( 'catalog_doctor_callback_status' );
	delete_option( 'catalog_doctor_sync_progress' );
	delete_option( 'catalog_doctor_hmac_nonce_lock' );
	delete_transient( 'catalog_doctor_mock_pairing' );
	delete_transient( 'catalog_doctor_callback_reject_log' );

	global $wpdb;

	$like = $wpdb->esc_like( 'catalog_doctor_job_lock_' ) . '%';
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
}

if ( is_multisite() ) {
	$catalog_doctor_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $catalog_doctor_site_ids as $catalog_doctor_site_id ) {
		switch_to_blog( (int) $catalog_doctor_site_id );
		catalog_doctor_delete_site_data();
		restore_current_blog();
	}
} else {
	catalog_doctor_delete_site_data();
}
