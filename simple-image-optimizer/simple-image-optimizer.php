<?php
/**
 * Plugin Name: Simple Image Optimizer
 * Plugin URI: https://sendix.fr
 * Description: Redimensionnement local et prudent des images, par lots avec reprise et conservation des URLs.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: SENDIX
 * Author URI: https://sendix.fr
 * License: GPL-2.0-or-later
 * Text Domain: simple-image-optimizer
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'SIO_VERSION', '1.0.0' );
define( 'SIO_FILE', __FILE__ );
define( 'SIO_DIR', __DIR__ . '/' );

spl_autoload_register( static function ( $class ) {
    $prefix = 'Sendix\\ImageOptimizer\\';
    if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
        return;
    }
    $name = substr( $class, strlen( $prefix ) );
    if ( ! preg_match( '/^[A-Za-z]+$/', $name ) ) {
        return;
    }
    $slug = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $name ) );
    $path = SIO_DIR . ( 'Admin' === $name ? 'admin/' : 'includes/' ) . 'class-' . $slug . '.php';
    if ( is_file( $path ) ) {
        require_once $path;
    }
} );

register_activation_hook( __FILE__, array( 'Sendix\\ImageOptimizer\\Installer', 'activate' ) );
add_action( 'plugins_loaded', static function () {
    load_plugin_textdomain( 'simple-image-optimizer', false, dirname( plugin_basename( SIO_FILE ) ) . '/languages' );
    if ( get_option( 'sio_schema_version' ) !== SIO_VERSION ) {
        \Sendix\ImageOptimizer\Installer::activate();
    }
    ( new \Sendix\ImageOptimizer\Plugin() )->register();
} );
