<?php
require dirname( __DIR__ ) . '/.dev/wordpress/wp-load.php';
use Sendix\ImageOptimizer\{PathGuard, Settings, JobManager, BatchProcessor, Lock, Installer};

$started = microtime( true );
$directory = PathGuard::root() . '/sio-stress'; wp_mkdir_p( $directory );
$im = imagecreatetruecolor( 8, 8 ); imagejpeg( $im, $directory . '/seed.jpg', 85 ); imagedestroy( $im );
$seed_hash = hash_file( 'sha256', $directory . '/seed.jpg' );
echo "Seeding 2000 media files...\n";
for ( $i = 1; $i <= 2000; $i++ ) {
    $relative = sprintf( 'sio-stress/photo-%04d.jpg', $i );
    $absolute = PathGuard::root() . '/' . $relative;
    copy( $directory . '/seed.jpg', $absolute );
    $existing = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s LIMIT 1", $relative ) );
    if ( ! $existing ) {
        wp_insert_attachment( array( 'post_title' => 'Stress ' . $i, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $absolute );
    }
    if ( 0 === $i % 500 ) { echo "$i / 2000 seeded\n"; }
}
$lock = new Lock(); $lock->acquire();
try {
    $jobs = new JobManager(); $settings = Settings::defaults(); $job = $jobs->create( 'simulate', $settings );
    $calls = 0; $max_batch = 0; $previous = 0;
    do {
        $snapshot = ( new BatchProcessor() )->tick( $job['id'] );
        $delta = (int) $snapshot['stats']['processed'] - $previous;
        if ( $delta > 5 ) { throw new RuntimeException( 'Batch exceeded 5 files.' ); }
        $max_batch = max( $max_batch, $delta ); $previous = (int) $snapshot['stats']['processed'];
        if ( ++$calls % 100 === 0 ) { echo "$calls calls; {$snapshot['stats']['processed']} / {$snapshot['stats']['total']} processed\n"; }
        if ( $calls > 1000 ) { throw new RuntimeException( 'Too many calls.' ); }
    } while ( 'running' === $snapshot['job']['status'] );
    $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path LIKE %s', $job['id'], 'sio-stress/%' ) );
    if ( 2000 !== $count || 'completed' !== $snapshot['job']['status'] ) { throw new RuntimeException( 'Incomplete persistent queue.' ); }
    for ( $i = 1; $i <= 2000; $i++ ) {
        if ( ! hash_equals( $seed_hash, hash_file( 'sha256', $directory . sprintf( '/photo-%04d.jpg', $i ) ) ) ) { throw new RuntimeException( 'Simulation changed a file.' ); }
    }
    $report = array( 'stress_files' => $count, 'calls' => $calls, 'max_processed_per_tick' => $max_batch,
        'seconds' => round( microtime( true ) - $started, 2 ), 'peak_memory_mb' => round( memory_get_peak_usage( true ) / 1048576, 2 ), 'state' => $snapshot['job']['status'], 'all_hashes_unchanged' => true );
    file_put_contents( dirname( __DIR__ ) . '/.dev/stress-results.json', wp_json_encode( $report, JSON_PRETTY_PRINT ) );
    echo wp_json_encode( $report, JSON_PRETTY_PRINT ) . "\n";
} finally { $lock->release(); }
