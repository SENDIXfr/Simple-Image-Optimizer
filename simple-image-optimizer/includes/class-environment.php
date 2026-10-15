<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Local handles, bounded streaming and PHP-FPM permissions are required; remote WP_Filesystem transports cannot provide these guarantees.

defined( 'ABSPATH' ) || exit;

/** Read-only diagnostics. Never installs extensions or changes PHP/server configuration. */
final class Environment {
	public static function report(): array {
		global $wpdb;
		$checks   = array();
		$checks[] = self::row(
			'PHP',
			version_compare( PHP_VERSION, '8.1', '>=' ),
			/* translators: %s: PHP version. */
			sprintf( __( '%s installed; minimum 8.1, recommended 8.3 or later.', 'simple-image-optimizer' ), PHP_VERSION )
		);
		$memory   = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$checks[] = self::row(
			__( 'PHP memory', 'simple-image-optimizer' ),
			$memory <= 0 || $memory >= 268435456,
			/* translators: %s: configured memory limit. */
			sprintf( __( '%s configured; 256 MB minimum recommended, 512 MB for large photos. Each file is checked separately.', 'simple-image-optimizer' ), ini_get( 'memory_limit' ) ),
			'warning'
		);
		$checks[]   = self::row(
			__( 'Local file locking', 'simple-image-optimizer' ),
			is_callable( 'flock' ),
			__( 'flock() is required. Shared storage must provide a reliable lock across all PHP workers.', 'simple-image-optimizer' )
		);
		$local      = false;
		$lock_ready = false;
		try {
			$root       = PathGuard::root();
			$local      = is_readable( $root ) && is_writable( $root );
			$lock_ready = is_readable( PathGuard::resolve( PathGuard::privateRelative() . '/lock', true ) );
		} catch ( \Throwable $e ) {
			/* The report below gives the recovery action without exposing server paths. */ }
		$checks[] = self::row(
			__( 'Uploads directory', 'simple-image-optimizer' ),
			$local,
			__( 'A local uploads directory readable and writable by PHP is required. Remote/offloaded files and descendant symlinks are excluded.', 'simple-image-optimizer' )
		);
		$checks[] = self::row(
			__( 'Prepared lock file', 'simple-image-optimizer' ),
			$lock_ready,
			__( 'If missing or unreadable, correct uploads permissions and reactivate the plugin.', 'simple-image-optimizer' )
		);
		$formats  = array();
		foreach ( array(
			'JPEG' => 'image/jpeg',
			'PNG'  => 'image/png',
			'WebP' => 'image/webp',
		) as $label => $mime ) {
			$formats[ $label ] = wp_image_editor_supports( array( 'mime_type' => $mime ) );
		}
		$supported = array_keys( array_filter( $formats ) );
		$checks[]  = self::row(
			__( 'WordPress image editor', 'simple-image-optimizer' ),
			! empty( $supported ),
			/* translators: %s: supported image formats. */
			$supported ? sprintf( __( 'Supported formats: %s. Imagick is preferred; GD is the fallback.', 'simple-image-optimizer' ), implode( ', ', $supported ) ) :
				__( 'Enable Imagick or GD with JPEG, PNG or WebP support to optimize images. Analysis and simulation remain available.', 'simple-image-optimizer' )
		);
		$openssl  = is_callable( 'openssl_encrypt' ) && is_callable( 'openssl_decrypt' ) && is_callable( 'openssl_get_cipher_methods' ) &&
			in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true );
		$checks[] = self::row(
			__( 'Encrypted backups', 'simple-image-optimizer' ),
			$openssl,
			__( 'OpenSSL with AES-256-GCM is required only when backups are enabled.', 'simple-image-optimizer' ),
			'warning'
		);
		$sqlite = defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE;
		$server = $wpdb->db_server_info();
		$version = $wpdb->db_version();
		$maria = stripos( $server, 'MariaDB' ) !== false;
		if ( $maria && preg_match( '/(\d+\.\d+\.\d+)-MariaDB/i', $server, $matches ) ) {
			$version = $matches[1];
		}
		$database_supported = ! $sqlite && version_compare( $version, $maria ? '10.11' : '8.0', '>=' );
		$checks[] = self::row(
			__( 'Database', 'simple-image-optimizer' ),
			$database_supported,
			$sqlite ? __( 'SQLite is used by the test environment. Production targets are MySQL 8.0+ or MariaDB 10.11+.', 'simple-image-optimizer' ) :
				/* translators: %s: database server version. */
				sprintf( __( '%s. Production targets: MySQL 8.0+ or MariaDB 10.11+.', 'simple-image-optimizer' ), $server ),
			'warning'
		);
		return array(
			'checks'       => $checks,
			'formats'      => $formats,
			'can_optimize' => $local && $lock_ready && is_callable( 'flock' ) && ! empty( $supported ),
		);
	}

	private static function row( string $label, bool $available, string $detail, string $severity = 'error' ): array {
		return array(
			'label'     => $label,
			'available' => $available,
			'detail'    => $detail,
			'status'    => $available ? 'ok' : $severity,
		);
	}

	public static function requireOptimization(): void {
		if ( ! self::report()['can_optimize'] ) {
			throw new \RuntimeException( __( 'Optimization is unavailable. Check Server requirements below: local writable uploads, flock() and a supported WordPress image editor are required.', 'simple-image-optimizer' ), 400 );
		}
	}

	public static function requireBackups(): void {
		if ( ! is_callable( 'openssl_encrypt' ) || ! is_callable( 'openssl_decrypt' ) || ! is_callable( 'openssl_get_cipher_methods' ) ||
			! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			throw new \RuntimeException( __( 'Encrypted backups require OpenSSL with AES-256-GCM support.', 'simple-image-optimizer' ), 400 );
		}
	}
}
