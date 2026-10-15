<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

defined( 'ABSPATH' ) || exit;

final class Logger {
	public static function write( int $job, string $level, string $path, string $message, int $saved = 0, string $event = '' ): void {
		global $wpdb;
		$ok = $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (job_id,event_key,level,path,message,saved,created_at) VALUES (%d,%s,%s,%s,%s,%d,%s)',
				Installer::table( 'logs' ),
				$job,
				$event ?: wp_generate_uuid4(),
				$level,
				$path,
				self::redact( $message ),
				max( 0, $saved ),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		if ( false === $ok ) {
			throw new \RuntimeException( __( 'Cannot save the database log.', 'simple-image-optimizer' ) );
		}
	}

	public static function redact( string $message ): string {
		// Avoid disclosing server paths in browser diagnostics and exported logs.
		$base = wp_normalize_path( wp_upload_dir( null, false )['basedir'] );
		return mb_safe_substr( str_replace( array( $base, str_replace( '/', '\\', $base ), ABSPATH ), array( '[uploads]', '[uploads]', '[wordpress]/' ), $message ), 2000 );
	}

	public static function recent( int $job ): array {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id,level,path,message,created_at FROM %i WHERE job_id=%d ORDER BY id DESC LIMIT 20', Installer::table( 'logs' ), $job ), ARRAY_A ) ?: array();
	}
}

function mb_safe_substr( string $text, int $length ): string {
	return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $length ) : substr( $text, 0, $length );
}
