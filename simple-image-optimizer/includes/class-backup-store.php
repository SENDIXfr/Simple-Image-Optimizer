<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Local handles, bounded streaming and PHP-FPM permissions are required; remote WP_Filesystem transports cannot provide these guarantees.
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink -- Only guarded internal temporary files are deleted; bypass deletion filters that could redirect cleanup outside uploads.

defined( 'ABSPATH' ) || exit;

/** Original bytes are encrypted in independent authenticated chunks, never publicly readable media. */
final class BackupStore {
	private const CHUNK = 1048576;

	private function key(): string {
		Environment::requireBackups();
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			throw new \RuntimeException( __( 'OpenSSL is required for backups.', 'simple-image-optimizer' ) );
		}
		add_option( 'sio_backup_key', base64_encode( random_bytes( 32 ) ), '', false );
		$key = base64_decode( (string) get_option( 'sio_backup_key' ), true );
		if ( false === $key || strlen( $key ) !== 32 ) {
			throw new \RuntimeException( __( 'Invalid backup key.', 'simple-image-optimizer' ) );
		}
		return $key;
	}

	public function create( string $relative, string $digest ): int {
		global $wpdb;
		$path   = PathGuard::resolve( $relative );
		$key    = $this->key();
		$token  = bin2hex( random_bytes( 32 ) );
		$output = PathGuard::resolve( PathGuard::privateRelative(), true ) . '/' . $token . '.sio';
		$in     = @fopen( $path, 'rb' );
		$out    = @fopen( $output, 'xb' );
		if ( ! is_resource( $in ) || ! is_resource( $out ) ) {
			if ( is_resource( $in ) ) {
				fclose( $in ); }
			if ( is_resource( $out ) ) {
				fclose( $out );
				@unlink( $output ); }
			throw new \RuntimeException( __( 'Cannot create the backup (permissions, disk space or quota).', 'simple-image-optimizer' ) );
		}
		$complete = false;
		try {
			$this->write( $out, "SIO1\n" );
			$hash  = hash_init( 'sha256' );
			$index = 0;
			while ( ! feof( $in ) ) {
				$plain = fread( $in, self::CHUNK );
				if ( false === $plain ) {
					throw new \RuntimeException( __( 'Backup reading was interrupted.', 'simple-image-optimizer' ) ); }
				if ( '' === $plain ) {
					break; }
				hash_update( $hash, $plain );
				$iv     = random_bytes( 12 );
				$tag    = '';
				$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $token . ':' . $index++ );
				if ( false === $cipher ) {
					throw new \RuntimeException( __( 'Encryption failed.', 'simple-image-optimizer' ) ); }
				$this->write( $out, pack( 'N', strlen( $cipher ) ) . $iv . $tag . $cipher );
			}
			if ( ! hash_equals( $digest, hash_final( $hash ) ) || ! fflush( $out ) ) {
				throw new \RuntimeException( __( 'The source changed or the backup is incomplete.', 'simple-image-optimizer' ) );
			}
			if ( function_exists( 'fsync' ) && ! fsync( $out ) ) {
				throw new \RuntimeException( __( 'Cannot synchronize the backup to disk.', 'simple-image-optimizer' ) );
			}
			fclose( $out );
			$out = null;
			$row = array(
				'token'        => $token,
				'path'         => $relative,
				'bytes'        => filesize( $path ),
				'content_hash' => $digest,
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			);
			// Read and authenticate the full encrypted backup before committing a replacement.
			$this->read( $row, static function () {} );
			if ( false === $wpdb->insert( $wpdb->prefix . 'sio_backups', $row ) ) {
				throw new \RuntimeException( __( 'Cannot save the backup record.', 'simple-image-optimizer' ) );
			}
			$complete = true;
			return (int) $wpdb->insert_id;
		} finally {
			fclose( $in );
			if ( is_resource( $out ) ) {
				fclose( $out ); }
			if ( ! $complete ) {
				@unlink( $output ); }
		}
	}

	private function write( $handle, string $data ): void {
		$offset = 0;
		while ( $offset < strlen( $data ) ) {
			$bytes = fwrite( $handle, substr( $data, $offset ) );
			if ( false === $bytes || 0 === $bytes ) {
				throw new \RuntimeException( __( 'Incomplete write: the disk is full or the quota was reached.', 'simple-image-optimizer' ) );
			}
			$offset += $bytes;
		}
	}

	public function read( array $row, callable $consume ): void {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $row['token'] ) ) {
			throw new \RuntimeException( __( 'Invalid backup reference.', 'simple-image-optimizer' ) );
		}
		$path  = PathGuard::resolve( PathGuard::privateRelative() . '/' . $row['token'] . '.sio', true );
		$in    = fopen( $path, 'rb' );
		$hash  = hash_init( 'sha256' );
		$index = 0;
		$key   = $this->key();
		try {
			if ( "SIO1\n" !== fread( $in, 5 ) ) {
				throw new \RuntimeException( __( 'Invalid backup header.', 'simple-image-optimizer' ) ); }
			while ( ! feof( $in ) ) {
				$raw = fread( $in, 4 );
				if ( '' === $raw ) {
					break; }
				if ( strlen( $raw ) !== 4 ) {
					throw new \RuntimeException( __( 'Truncated backup.', 'simple-image-optimizer' ) ); }
				$length = unpack( 'N', $raw )[1];
				if ( $length < 1 || $length > self::CHUNK ) {
					throw new \RuntimeException( __( 'Invalid backup chunk.', 'simple-image-optimizer' ) ); }
				$iv     = fread( $in, 12 );
				$tag    = fread( $in, 16 );
				$cipher = fread( $in, $length );
				if ( strlen( $iv ) !== 12 || strlen( $tag ) !== 16 || strlen( $cipher ) !== $length ) {
					throw new \RuntimeException( __( 'Truncated backup.', 'simple-image-optimizer' ) );
				}
				$plain = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $row['token'] . ':' . $index++ );
				if ( false === $plain ) {
					throw new \RuntimeException( __( 'Backup authentication failed.', 'simple-image-optimizer' ) ); }
				hash_update( $hash, $plain );
				$consume( $plain );
			}
			if ( ! hash_equals( $row['content_hash'], hash_final( $hash ) ) ) {
				throw new \RuntimeException( __( 'Backup checksum mismatch.', 'simple-image-optimizer' ) );
			}
		} finally {
			fclose( $in );
		}
	}
}
