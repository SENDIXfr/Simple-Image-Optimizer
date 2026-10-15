<?php
require dirname( __DIR__ ) . '/.dev/wordpress/wp-load.php';
use Sendix\ImageOptimizer\{Environment, Settings, Lock, JobManager, BatchProcessor};

$mode = $argv[1] ?? 'normal';
$checks = 0;
function expect_requirement( bool $ok, string $description ): void {
    global $checks;
    if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $description ); }
    $checks++; echo 'PASS: ' . $description . PHP_EOL;
}
$report = Environment::report();
if ( 'no-lock' === $mode ) {
    expect_requirement( ! $report['can_optimize'], 'Disabled flock makes optimization unavailable' );
    $rejected = false;
    try { ( new Lock() )->acquire(); } catch ( RuntimeException $e ) { $rejected = 400 === $e->getCode(); }
    expect_requirement( $rejected, 'Disabled flock returns a controlled prerequisite error' );
} elseif ( 'no-editor' === $mode ) {
    expect_requirement( ! $report['can_optimize'] && ! array_filter( $report['formats'] ), 'No image engine: diagnostics report optimization unavailable' );
    $rejected = false;
    try { Environment::requireOptimization(); } catch ( RuntimeException $e ) { $rejected = 400 === $e->getCode(); }
    expect_requirement( $rejected, 'Missing encoder produces an explicit error before optimization' );
    $jobs = new JobManager(); $lock = new Lock(); $lock->acquire();
    try {
        $job = $jobs->create( 'simulate', Settings::defaults() );
        for ( $i=0; $i<100; $i++ ) {
            $state = ( new BatchProcessor() )->tick( $job['id'] );
            if ( 'running' !== $state['job']['status'] ) { break; }
        }
        expect_requirement( 'completed' === $state['job']['status'], 'Simulation works without GD or Imagick' );
    } finally { $lock->release(); }
} elseif ( 'no-cipher' === $mode ) {
    $rejected = false;
    try { Settings::sanitize( array( 'backup' => true ) ); } catch ( RuntimeException $e ) { $rejected = 400 === $e->getCode(); }
    expect_requirement( $rejected, 'Missing AES cipher capability blocks encrypted backups safely' );
} else {
    expect_requirement( $report['can_optimize'], 'Supported local environment is available for optimization' );
    expect_requirement( count( array_filter( $report['formats'] ) ) === 3, 'JPEG, PNG and WebP support detected' );
}
echo "$checks prerequisite assertions passed ($mode).\n";
