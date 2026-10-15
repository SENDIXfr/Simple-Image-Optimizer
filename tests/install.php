<?php
// Local test fixture only. Never included in the installable plugin archive.
define( 'WP_INSTALLING', true );
echo "Bootstrap...\n";
require ( getenv( 'SIO_TEST_WP' ) ?: dirname( __DIR__ ) . '/.dev/wordpress' ) . '/wp-load.php';
echo "Bootstrap OK\n";
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
add_filter( 'pre_wp_mail', '__return_true' );
if ( ! is_blog_installed() ) {
    echo "Installing...\n";
    wp_install( 'Simple Image Optimizer — tests', 'sio_admin', 'sio-tests@example.invalid', true, '', 'SioLocalOnly-2026-Test!' );
}
echo "Activating...\n";
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$result = activate_plugin( 'simple-image-optimizer/simple-image-optimizer.php' );
if ( is_wp_error( $result ) ) { fwrite( STDERR, $result->get_error_message() ); exit( 1 ); }
echo 'WordPress ' . get_bloginfo( 'version' ) . ' installé, plugin activé.' . PHP_EOL;
