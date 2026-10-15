<?php
// Exercise WordPress' native plugin installer against a fresh isolated destination.
$root = dirname( __DIR__ );
define( 'WP_PLUGIN_DIR', str_replace( '\\', '/', $root ) . '/.dev/zip-install' );
define( 'WP_PLUGIN_URL', 'http://127.0.0.1:8097/zip-install' );
require $root . '/.dev/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
wp_mkdir_p( WP_PLUGIN_DIR );
$skin = new Automatic_Upgrader_Skin();
$upgrader = new Plugin_Upgrader( $skin );
$source_data = get_plugin_data( $root . '/simple-image-optimizer/simple-image-optimizer.php', false, false );
$result = $upgrader->install( $root . '/dist/simple-image-optimizer-' . $source_data['Version'] . '.zip', array( 'overwrite_package' => true ) );
if ( is_wp_error( $result ) || true !== $result ) {
    throw new RuntimeException( 'Native ZIP install failed: ' . ( is_wp_error( $result ) ? $result->get_error_message() : wp_json_encode( $skin->get_errors() ) ) );
}
$entry = WP_PLUGIN_DIR . '/simple-image-optimizer/simple-image-optimizer.php';
$data = get_plugin_data( $entry, false, false );
if ( 'Simple Image Optimizer' !== $data['Name'] || 'SENDIX' !== $data['Author'] || $source_data['Version'] !== $data['Version'] ) {
    throw new RuntimeException( 'Installed header is invalid.' );
}
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/simple-image-optimizer', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
    if ( ! $file->isFile() ) { continue; }
    $relative = substr( $file->getPathname(), strlen( $root . '/simple-image-optimizer' ) );
    $installed = WP_PLUGIN_DIR . '/simple-image-optimizer' . $relative;
    if ( ! is_file( $installed ) || ! hash_equals( hash_file( 'sha256', $file->getPathname() ), hash_file( 'sha256', $installed ) ) ) {
        throw new RuntimeException( 'Installed file differs: ' . $relative );
    }
}
echo "PASS: native WordPress ZIP installer, valid header and all installed files match source\n";
