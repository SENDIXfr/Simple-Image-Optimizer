<?php
require dirname( __DIR__ ) . '/.dev/wordpress/wp-load.php';
use Sendix\ImageOptimizer\{Installer, Settings, JobManager, PathGuard};

$saved_settings = Settings::get();
$key = get_option( 'sio_backup_key' );
$token = get_option( 'sio_private_token' );
$job = ( new JobManager() )->current();
$backups = $wpdb->get_results( 'SELECT * FROM ' . Installer::table( 'backups' ), ARRAY_A );
$custom = $saved_settings; $custom['max_height'] = 1777; $custom['quality'] = 88;
update_option( 'sio_settings', $custom, false );
update_option( 'sio_schema_version', '1.0.0', false );
Installer::activate();
if ( Settings::get() !== $custom || get_option( 'sio_backup_key' ) !== $key || get_option( 'sio_private_token' ) !== $token ||
    ( new JobManager() )->current() !== $job || $wpdb->get_results( 'SELECT * FROM ' . Installer::table( 'backups' ), ARRAY_A ) !== $backups ||
    get_option( 'sio_schema_version' ) !== SENDIX_SIO_VERSION ) {
    throw new RuntimeException( 'Upgrade did not preserve existing data.' );
}
update_option( 'sio_settings', $saved_settings, false );
echo "PASS: 1.0.0 upgrade preserves custom settings, current job, backup records, private folder and encryption key\n";
