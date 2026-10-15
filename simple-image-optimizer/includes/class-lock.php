<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

/** A request-scoped OS lock: no stale lease, released even when PHP is terminated. */
final class Lock {
    private $handle = null;

    public function acquire(): void {
        $path = PathGuard::resolve( PathGuard::privateRelative() . '/lock', true );
        $this->handle = @fopen( $path, 'rb' );
        if ( false === $this->handle || ! @flock( $this->handle, LOCK_EX | LOCK_NB ) ) {
            $this->release();
            throw new \RuntimeException( 'Une requête est déjà en cours, ou le stockage ne permet pas le verrouillage. Réessayez après la fin du lot.', 409 );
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
