<?php
/**
 * Plugin Name: Simple Image Optimizer
 * Plugin URI: https://sendix.fr
 * Description: Safely resize local images in resumable batches while keeping their URLs and formats.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: SENDIX
 * Author URI: https://sendix.fr
 * License: GPL-2.0-or-later
 * Text Domain: simple-image-optimizer
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'SENDIX_SIO_VERSION', '1.1.0' );
define( 'SENDIX_SIO_FILE', __FILE__ );
define( 'SENDIX_SIO_DIR', __DIR__ . '/' );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'Sendix\\ImageOptimizer\\';
		if ( strncmp( $class, $prefix, strlen( $prefix ) ) !== 0 ) {
			return;
		}
		$name = substr( $class, strlen( $prefix ) );
		if ( ! preg_match( '/^[A-Za-z]+$/', $name ) ) {
			return;
		}
		$slug = strtolower( preg_replace( '/(?<!^)[A-Z]/', '-$0', $name ) );
		$path = SENDIX_SIO_DIR . ( 'Admin' === $name ? 'admin/' : 'includes/' ) . 'class-' . $slug . '.php';
		if ( is_file( $path ) ) {
			require_once $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'Sendix\\ImageOptimizer\\Installer', 'activate' ) );
add_action(
	'init',
	static function () {
		// Bundled French is available offline; WordPress.org language packs can override it.
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The installable ZIP bundles offline translations outside WordPress.org hosting.
		load_plugin_textdomain( 'simple-image-optimizer', false, dirname( plugin_basename( SENDIX_SIO_FILE ) ) . '/languages' );
		if ( get_option( 'sio_schema_version' ) !== SENDIX_SIO_VERSION ) {
			\Sendix\ImageOptimizer\Installer::activate();
		}
		( new \Sendix\ImageOptimizer\Plugin() )->register();
	}
);
