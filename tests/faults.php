<?php
namespace Sendix\ImageOptimizer;

// Deterministic fault injection limited to the test process, no production filters or bypass endpoints.
function disk_free_space( string $directory ) {
    return ! empty( $GLOBALS['sio_test_disk_full'] ) ? 1 : \disk_free_space( $directory );
}
function is_writable( string $path ): bool {
    return ( $GLOBALS['sio_test_readonly'] ?? '' ) === $path ? false : \is_writable( $path );
}
function rename( string $from, string $to ): bool {
    return ! empty( $GLOBALS['sio_test_rename_failure'] ) ? false : \rename( $from, $to );
}
function fwrite( $handle, string $data ) {
    return ! empty( $GLOBALS['sio_test_quota'] ) ? false : \fwrite( $handle, $data );
}
