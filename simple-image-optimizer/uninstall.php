<?php
/** Remove operational DB data, retain encrypted backups and their decryption key. */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit uninstall removes only this plugin's operational tables; encrypted backup records and keys are retained.

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function sendix_sio_uninstall_site(): void {
	global $wpdb;
	foreach ( array( 'jobs', 'items', 'refs', 'dirs', 'logs', 'history' ) as $suffix ) {
		$table = $wpdb->prefix . 'sio_' . $suffix;
		// Table identifiers derive exclusively from the trusted WordPress prefix and literal suffixes.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}
	foreach ( array( 'sio_settings', 'sio_schema_version', 'sio_setup_error' ) as $option ) {
		delete_option( $option ); }
	// sio_backups, sio_backup_key and sio_private_token intentionally survive uninstall.
	// A reinstall restores the authenticated downloads. Never delete any uploaded image here.
}

if ( is_multisite() ) {
	$sendix_sio_offset = 0;
	do {
		$sendix_sio_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $sendix_sio_offset,
			)
		);
		foreach ( $sendix_sio_sites as $sendix_sio_id ) {
			switch_to_blog( $sendix_sio_id );
			sendix_sio_uninstall_site();
			restore_current_blog(); }
		$sendix_sio_offset += count( $sendix_sio_sites );
	} while ( count( $sendix_sio_sites ) === 100 );
} else {
	sendix_sio_uninstall_site(); }
