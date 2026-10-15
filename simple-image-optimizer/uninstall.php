<?php
/** Remove operational DB data, retain encrypted backups and their decryption key. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function sio_uninstall_site(): void {
    global $wpdb;
    foreach ( array( 'jobs', 'items', 'refs', 'dirs', 'logs', 'history' ) as $suffix ) {
        $table = $wpdb->prefix . 'sio_' . $suffix;
        // Table identifiers derive exclusively from the trusted WordPress prefix and literal suffixes.
        $wpdb->query( "DROP TABLE IF EXISTS `$table`" );
    }
    foreach ( array( 'sio_settings', 'sio_schema_version', 'sio_setup_error' ) as $option ) { delete_option( $option ); }
    // sio_backups, sio_backup_key and sio_private_token intentionally survive uninstall.
    // A reinstall restores the authenticated downloads. Never delete any uploaded image here.
}

if ( is_multisite() ) {
    $offset = 0;
    do {
        $sites = get_sites( array( 'fields' => 'ids', 'number' => 100, 'offset' => $offset ) );
        foreach ( $sites as $id ) { switch_to_blog( $id ); sio_uninstall_site(); restore_current_blog(); }
        $offset += count( $sites );
    } while ( count( $sites ) === 100 );
} else { sio_uninstall_site(); }
