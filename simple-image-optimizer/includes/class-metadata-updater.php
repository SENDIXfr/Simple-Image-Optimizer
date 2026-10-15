<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

defined( 'ABSPATH' ) || exit;

final class MetadataUpdater {
	public function sync( int $job, string $relative, array $receipt ): void {
		global $wpdb;
		$refs = $wpdb->get_results( $wpdb->prepare( 'SELECT attachment_id,role,size_name FROM %i WHERE job_id=%d AND path_hash=%s', Installer::table( 'refs' ), $job, hash( 'sha256', $relative ) ), ARRAY_A );
		Installer::checkDatabase();
		foreach ( $refs as $ref ) {
			$id = (int) $ref['attachment_id'];
			if ( ! get_post( $id ) ) {
				continue; }
			$meta = wp_get_attachment_metadata( $id );
			$meta = is_array( $meta ) ? $meta : array();
			if ( 'main' === $ref['role'] ) {
				$current = get_attached_file( $id, true );
				if ( ! $current || PathGuard::relative( $current ) !== $relative ) {
					// Another media editor detached this file. Do not overwrite its new metadata.
					continue;
				}
				$meta['width']    = (int) $receipt['width'];
				$meta['height']   = (int) $receipt['height'];
				$meta['filesize'] = (int) $receipt['bytes_after'];
				$meta['file']     = $relative;
				if ( isset( $meta['image_meta']['orientation'] ) ) {
					$meta['image_meta']['orientation'] = 1; }
			} elseif ( 'thumbnail' === $ref['role'] ) {
				$name = $ref['size_name'];
				if ( empty( $meta['sizes'][ $name ] ) ) {
					continue; }
				$current = get_attached_file( $id, true );
				if ( ! $current ) {
					continue; }
				$directory = dirname( PathGuard::relative( $current ) );
				$size_path = ( '.' === $directory ? '' : $directory . '/' ) . $meta['sizes'][ $name ]['file'];
				if ( $size_path !== $relative ) {
					continue; }
				$meta['sizes'][ $name ]['width']     = (int) $receipt['width'];
				$meta['sizes'][ $name ]['height']    = (int) $receipt['height'];
				$meta['sizes'][ $name ]['filesize']  = (int) $receipt['bytes_after'];
				$meta['sizes'][ $name ]['mime-type'] = $receipt['mime'];
			} else {
				// original_image is a filename reference. Keep it; do not replace the attachment's full URL.
				continue;
			}
			wp_update_attachment_metadata( $id, $meta );
			$stored = wp_get_attachment_metadata( $id, true );
			$actual = 'main' === $ref['role'] ? $stored : ( $stored['sizes'][ $ref['size_name'] ] ?? array() );
			if ( (int) ( $actual['width'] ?? 0 ) !== (int) $receipt['width'] || (int) ( $actual['height'] ?? 0 ) !== (int) $receipt['height'] || (int) ( $actual['filesize'] ?? 0 ) !== (int) $receipt['bytes_after'] ) {
				throw new \RuntimeException( __( 'Metadata update could not be confirmed. This batch remains recoverable.', 'simple-image-optimizer' ) );
			}
			clean_post_cache( $id );
		}
	}
}
