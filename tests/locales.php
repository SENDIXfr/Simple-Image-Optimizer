<?php
require dirname( __DIR__ ) . '/.dev/wordpress/wp-load.php';
use Sendix\ImageOptimizer\{Settings, ImageInspector, ImageException, Environment, PathGuard};

$passed = 0;
function locale_assert( bool $value, string $message ): void {
    global $passed;
    if ( ! $value ) { throw new RuntimeException( 'FAIL: ' . $message ); }
    $passed++; echo 'PASS: ' . $message . PHP_EOL;
}
foreach ( array( 'fr_FR' => 'Paramètres', 'en_US' => 'Settings' ) as $locale => $expected ) {
    switch_to_locale( $locale );
    load_textdomain( 'simple-image-optimizer', SENDIX_SIO_DIR . 'languages/simple-image-optimizer-' . $locale . '.mo', $locale );
    locale_assert( __( 'Settings', 'simple-image-optimizer' ) === $expected, 'PHP strings translated in ' . $locale );
    $message = '';
    try { Settings::sanitize( array( 'max_height' => 0 ) ); } catch ( RuntimeException $e ) { $message = $e->getMessage(); }
    locale_assert( str_contains( $message, 'fr_FR' === $locale ? 'Valeur hors limites' : 'Value out of range' ), 'Validation errors translated in ' . $locale );
    locale_assert( str_contains( Environment::report()['checks'][1]['label'], 'fr_FR' === $locale ? 'Mémoire' : 'memory' ), 'Server requirements translated in ' . $locale );
    $animated = false;
    try { ( new ImageInspector() )->inspect( PathGuard::resolve( 'sio-tests/animated.png' ), Settings::defaults() ); }
    catch ( ImageException $e ) { $animated = 'animated' === $e->reason; }
    locale_assert( $animated, 'Animation skip reason is independent of language in ' . $locale );
    restore_previous_locale();
}
echo "$passed locale assertions passed.\n";
