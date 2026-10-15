<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	public function register(): void {
		( new Admin() )->register();
		add_filter( 'wp_handle_upload', array( $this, 'upload' ), 20, 2 );
		// WordPress uses this same filter for upload and sideload, before metadata/subsizes generation.
	}

	public function upload( array $upload, string $context = 'upload' ): array {
		$settings = Settings::get();
		if ( ! $settings['auto_upload'] || empty( $upload['file'] ) || ! empty( $upload['error'] ) ||
			! in_array( $upload['type'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return $upload; }
		$lock     = new Lock();
		$relative = '';
		try {
			$lock->acquire();
			$relative = PathGuard::relative( $upload['file'] );
			$result   = ( new ImageProcessor() )->process( $relative, $settings );
			$outcomes = array( 'optimized' => __( 'Optimized', 'simple-image-optimizer' ), 'unchanged' => __( 'Unchanged', 'simple-image-optimizer' ), 'no_gain' => __( 'No gain', 'simple-image-optimizer' ), 'already_done' => __( 'Already checked', 'simple-image-optimizer' ) );
			/* translators: %s: optimization outcome identifier. */
			Logger::write( 0, 'info', $relative, sprintf( __( 'Automatic upload: %s.', 'simple-image-optimizer' ), $outcomes[ $result['outcome'] ] ), $result['saved'] );
		} catch ( \Throwable $e ) {
			// Never reject a valid upload because optimization is unavailable or the bulk lock is held.
			try {
				/* translators: %s: optimization error. */
				Logger::write( 0, 409 === $e->getCode() ? 'warning' : 'error', $relative, sprintf( __( 'Upload kept: %s', 'simple-image-optimizer' ), $e->getMessage() ) );
			} catch ( \Throwable $ignored ) {
				/* Upload remains usable even if the log DB is unavailable. */ }
		} finally {
			$lock->release(); }
		return $upload;
	}
}
