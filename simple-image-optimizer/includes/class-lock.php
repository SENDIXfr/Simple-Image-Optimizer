<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Local handles, bounded streaming and PHP-FPM permissions are required; remote WP_Filesystem transports cannot provide these guarantees.

defined( 'ABSPATH' ) || exit;

/** A request-scoped OS lock: no stale lease, released even when PHP is terminated. */
final class Lock {
	private $handle = null;

	public function acquire(): void {
		if ( ! is_callable( 'flock' ) ) {
			throw new \RuntimeException( __( 'The server has disabled flock(). Ask your host to enable local file locking.', 'simple-image-optimizer' ), 400 );
		}
		$path         = PathGuard::resolve( PathGuard::privateRelative() . '/lock', true );
		$this->handle = @fopen( $path, 'rb' );
		if ( false === $this->handle || ! @flock( $this->handle, LOCK_EX | LOCK_NB ) ) {
			$this->release();
			throw new \RuntimeException( __( 'Another request is running, or this storage does not support locking. Try again after the batch finishes.', 'simple-image-optimizer' ), 409 );
		}
	}

	public function release(): void {
		if ( is_resource( $this->handle ) ) {
			flock( $this->handle, LOCK_UN );
			fclose( $this->handle );
		}
		$this->handle = null;
	}

	public function __destruct() {
		$this->release();
	}
}
