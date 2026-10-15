<?php
require dirname( __DIR__ ) . '/.dev/wordpress/wp-load.php';
$lock = new Sendix\ImageOptimizer\Lock();
try {
    $lock->acquire();
    echo "ACQUIRED\n";
    if ( 'hold' === ( $argv[1] ?? '' ) ) { sleep( 35 ); }
    else { echo "Unexpected acquisition during another process\n"; exit( 1 ); }
} catch ( RuntimeException $e ) {
    if ( 'probe' === ( $argv[1] ?? '' ) && 409 === $e->getCode() ) { echo "PASS: independent PHP process blocked by shared flock\n"; exit( 0 ); }
    throw $e;
} finally { $lock->release(); }
