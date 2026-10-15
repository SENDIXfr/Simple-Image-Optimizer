<?php
require __DIR__ . '/faults.php';
require ( getenv( 'SIO_TEST_WP' ) ?: dirname( __DIR__ ) . '/.dev/wordpress' ) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

use Sendix\ImageOptimizer\{Settings, ImageProcessor, ImageInspector, PathGuard, Installer, Lock, JobManager, BatchProcessor, BackupStore, Plugin};

// This script explicitly targets the disposable .dev WordPress above.
foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment'" ) as $old_id ) {
    $wpdb->delete( $wpdb->postmeta, array( 'post_id' => $old_id ) );
    $wpdb->delete( $wpdb->posts, array( 'ID' => $old_id ) );
}
foreach ( array( 'jobs', 'items', 'refs', 'dirs', 'logs', 'history' ) as $table ) { $wpdb->query( 'DELETE FROM ' . Installer::table( $table ) ); }
update_option( 'sio_settings', Settings::defaults(), false );

$passed = 0;
function check( bool $condition, string $message ): void {
    global $passed;
    if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $message ); }
    $passed++; echo 'PASS: ' . $message . PHP_EOL;
}
function rejected( callable $fn, string $message ): void {
    $failed = false;
    try { $fn(); } catch ( Throwable $e ) { $failed = true; }
    check( $failed, $message );
}
function fixture( string $name, int $w, int $h, string $format = 'jpeg', int $quality = 95 ): string {
    $dir = PathGuard::root() . '/sio-tests'; wp_mkdir_p( $dir );
    $path = $dir . '/' . $name;
    $im = imagecreatetruecolor( $w, $h );
    if ( 'png' === $format ) {
        imagealphablending( $im, false ); imagesavealpha( $im, true );
        imagefill( $im, 0, 0, imagecolorallocatealpha( $im, 0, 0, 0, 127 ) );
    }
    for ( $y = 80; $y < $h - 80; $y += 7 ) {
        $color = imagecolorallocate( $im, ( $y * 37 ) % 256, ( $y * 19 ) % 256, ( $y * 7 ) % 256 );
        imagefilledrectangle( $im, 80, $y, $w - 80, min( $h - 80, $y + 3 ), $color );
    }
    if ( 'jpeg' === $format ) { imagejpeg( $im, $path, $quality ); }
    elseif ( 'png' === $format ) { imagepng( $im, $path, 0 ); }
    else { imagewebp( $im, $path, $quality ); }
    imagedestroy( $im );
    return 'sio-tests/' . $name;
}
function digest( string $relative ): string { return hash_file( 'sha256', PathGuard::resolve( $relative ) ); }
function attach( string $relative, array $extra = array() ): int {
    $path = PathGuard::resolve( $relative ); $size = getimagesize( $path );
    $id = wp_insert_attachment( array( 'post_title' => basename( $relative ), 'post_mime_type' => $size['mime'], 'post_status' => 'inherit' ), $path );
    wp_update_attachment_metadata( $id, array_merge( array( 'width' => $size[0], 'height' => $size[1], 'file' => $relative, 'filesize' => filesize( $path ), 'sizes' => array(), 'image_meta' => array( 'orientation' => 1, 'credit' => 'SENDIX test' ) ), $extra ) );
    return $id;
}
function run_job( string $mode, array $settings ): array {
    $lock = new Lock(); $lock->acquire();
    try {
        $jobs = new JobManager(); $job = $jobs->create( $mode, $settings );
        for ( $i = 0; $i < 500; $i++ ) {
            $snapshot = ( new BatchProcessor() )->tick( $job['id'] );
            if ( 'running' !== $snapshot['job']['status'] ) { return $snapshot; }
        }
        throw new RuntimeException( 'Job did not finish.' );
    } finally { $lock->release(); }
}

$settings = Settings::defaults(); $processor = new ImageProcessor();
$relative = fixture( 'landscape.jpg', 4000, 3000 );
$result = $processor->process( $relative, $settings );
$size = getimagesize( PathGuard::resolve( $relative ) );
check( 'optimized' === $result['outcome'] && 2560 === $size[0] && 1920 === $size[1], 'JPEG 4000 x 3000 => 2560 x 1920' );
$small = fixture( 'small.jpg', 1200, 1800 ); $before = digest( $small );
check( 'unchanged' === $processor->process( $small, $settings )['outcome'] && $before === digest( $small ), 'JPEG 1200 x 1800 strictement inchangé' );
$png = fixture( 'transparent.png', 2600, 2300, 'png' );
check( 'optimized' === $processor->process( $png, $settings )['outcome'], 'PNG redimensionné' );
$image = imagecreatefrompng( PathGuard::resolve( $png ) );
check( 127 === ( ( imagecolorat( $image, 0, 0 ) >> 24 ) & 127 ), 'Transparence PNG préservée' ); imagedestroy( $image );
$webp = fixture( 'photo.webp', 2800, 2300, 'webp', 100 );
$processor->process( $webp, $settings );
check( 'image/webp' === getimagesize( PathGuard::resolve( $webp ) )['mime'], 'Format WebP conservé' );
$alpha = fixture( 'alpha.webp', 2600, 2300, 'png' );
$im = imagecreatefrompng( PathGuard::resolve( $alpha ) );
$alpha_path = PathGuard::root() . '/sio-tests/alpha-real.webp'; imagewebp( $im, $alpha_path, 100 ); imagedestroy( $im );
$processor->process( 'sio-tests/alpha-real.webp', $settings );
$im = imagecreatefromwebp( $alpha_path ); check( 127 === ( ( imagecolorat( $im, 0, 0 ) >> 24 ) & 127 ), 'Transparence WebP préservée' ); imagedestroy( $im );

$exif = fixture( 'exif.jpg', 3200, 2200 );
$path = PathGuard::resolve( $exif );
$tiff = 'II' . pack( 'vV', 42, 8 ) . pack( 'v', 1 ) . pack( 'vvVv', 274, 3, 1, 6 ) . "\0\0" . pack( 'V', 0 );
$segment = "Exif\0\0" . $tiff; $content = file_get_contents( $path );
file_put_contents( $path, substr( $content, 0, 2 ) . "\xff\xe1" . pack( 'n', strlen( $segment ) + 2 ) . $segment . substr( $content, 2 ) );
$processor->process( $exif, $settings ); $size = getimagesize( $path );
check( 1320 === $size[0] && 1920 === $size[1], 'EXIF orientation 6 appliquée avant le calcul du ratio' );
check( 1 === ( new ImageInspector() )->inspect( $path, $settings )['orientation'], 'Orientation de sortie normalisée' );

$wide = fixture( 'wide.jpg', 4000, 1800 );
check( ! $processor->inspect( $wide, $settings )['eligible'], 'Largeur illimitée par défaut' );
$custom = $settings; $custom['max_width'] = 2000; $processor->process( $wide, $custom );
check( 2000 === getimagesize( PathGuard::resolve( $wide ) )[0], 'Largeur optionnelle respectée' );

$bad = PathGuard::root() . '/sio-tests/corrupt.jpg'; file_put_contents( $bad, 'not a jpeg' );
rejected( fn() => $processor->process( 'sio-tests/corrupt.jpg', $settings ), 'Fichier corrompu refusé' );
check( 'not a jpeg' === file_get_contents( $bad ), 'Fichier corrompu non modifié' );
$truncated = fixture( 'truncated.jpg', 2500, 2300 ); $p = PathGuard::resolve( $truncated ); file_put_contents( $p, substr( file_get_contents( $p ), 0, -4 ) );
rejected( fn() => $processor->process( $truncated, $settings ), 'JPEG tronqué refusé' );
$animated = fixture( 'animated.png', 2200, 2300, 'png' ); $p = PathGuard::resolve( $animated ); $content = file_get_contents( $p );
$actl = 'acTL' . pack( 'NN', 2, 0 ); $chunk = pack( 'N', 8 ) . $actl . pack( 'N', crc32( $actl ) );
file_put_contents( $p, substr( $content, 0, 33 ) . $chunk . substr( $content, 33 ) );
$before = digest( $animated ); rejected( fn() => $processor->process( $animated, $settings ), 'APNG animé ignoré' );
check( $before === digest( $animated ), 'Animation conservée à l’identique' );
$animated_webp_path = PathGuard::root() . '/sio-tests/animated.webp';
$vp8x = "VP8X" . pack( 'V', 10 ) . "\x02\0\0\0" . substr( pack( 'V', 2199 ), 0, 3 ) . substr( pack( 'V', 2299 ), 0, 3 );
$anim = 'ANIM' . pack( 'V', 6 ) . str_repeat( "\0", 6 ); $webp_content = 'WEBP' . $vp8x . $anim;
file_put_contents( $animated_webp_path, 'RIFF' . pack( 'V', strlen( $webp_content ) ) . $webp_content );
rejected( fn() => $processor->process( 'sio-tests/animated.webp', $settings ), 'Conteneur WebP animé ignoré' );

$protected = fixture( 'protected.jpg', 2500, 2400 ); $before = digest( $protected );
$GLOBALS['sio_test_readonly'] = PathGuard::resolve( $protected );
rejected( fn() => $processor->process( $protected, $settings ), 'Droits insuffisants : refus avant encodage (injection)' );
unset( $GLOBALS['sio_test_readonly'] );
$GLOBALS['sio_test_disk_full'] = true;
rejected( fn() => $processor->process( $protected, $settings ), 'Disque plein : refus avant encodage (injection)' );
unset( $GLOBALS['sio_test_disk_full'] );
$GLOBALS['sio_test_rename_failure'] = true;
rejected( fn() => $processor->process( $protected, $settings ), 'Échec du remplacement atomique (injection)' );
unset( $GLOBALS['sio_test_rename_failure'] );
check( $before === digest( $protected ), 'Source intacte après erreurs d’écriture' );
check( ! glob( dirname( PathGuard::resolve( $protected ) ) . '/.sio-tmp-*' ), 'Temporaires nettoyés après erreur' );
$GLOBALS['sio_test_quota'] = true; $backup = $settings; $backup['backup'] = true;
rejected( fn() => $processor->process( $protected, $backup ), 'Quota pendant sauvegarde : remplacement refusé (injection)' );
unset( $GLOBALS['sio_test_quota'] );
check( $before === digest( $protected ), 'Source intacte après quota de sauvegarde' );
$old_limit = ini_get( 'memory_limit' ); ini_set( 'memory_limit', ( (int) ceil( memory_get_usage( true ) / 1048576 ) + 8 ) . 'M' );
rejected( fn() => $processor->process( $protected, $settings ), 'Budget mémoire insuffisant : refus avant décodage' );
ini_set( 'memory_limit', $old_limit );
$result = $processor->process( $protected, $backup );
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'backups' ) . ' WHERE id=%d', $result['backup_id'] ), ARRAY_A );
$restored = ''; ( new BackupStore() )->read( $row, function ( $bytes ) use ( &$restored ) { $restored .= $bytes; } );
check( hash( 'sha256', $restored ) === $before, 'Sauvegarde chiffrée déchiffrable et identique à la source' );

$nogain = fixture( 'no-gain.jpg', 2500, 2400, 'jpeg', 1 ); $before = digest( $nogain );
$hq = $settings; $hq['quality'] = 100;
$result = $processor->process( $nogain, $hq );
check( 'no_gain' === $result['outcome'] && $before === digest( $nogain ), 'Résultat plus lourd : original conservé' );
check( 'already_done' === $processor->process( $nogain, $hq )['outcome'], 'Pas de réencodage répété d’un fichier sans gain' );

foreach ( array( '../outside.jpg', '/outside.jpg', 'https://example.invalid/x.jpg', 'sio-tests/../../outside.jpg' ) as $invalid ) {
    rejected( fn() => PathGuard::resolve( $invalid ), 'Chemin arbitraire refusé : ' . $invalid );
}
rejected( fn() => PathGuard::resolve( PathGuard::privateRelative() . '/lock' ), 'Fichiers internes exclus de l’optimisation' );
$lock = new Lock(); $lock->acquire();
rejected( fn() => ( new Lock() )->acquire(), 'Deux traitements simultanés exclus par flock' );
$lock->release(); $second = new Lock(); $second->acquire(); $second->release();
check( true, 'Verrou libéré après la requête' );

$main = fixture( 'library-scaled.jpg', 2800, 2300 ); $original = fixture( 'library.jpg', 4000, 3000 ); $thumb = fixture( 'library-2400.jpg', 2400, 2200 );
$id = attach( $main, array( 'original_image' => 'library.jpg', 'sizes' => array( 'large' => array( 'file' => 'library-2400.jpg', 'width' => 2400, 'height' => 2200, 'mime-type' => 'image/jpeg' ) ) ) );
$duplicate = attach( $main );
$small_id = attach( $small ); $bad_id = wp_insert_attachment( array( 'post_title' => 'Corrupt', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $bad );
$url = wp_get_attachment_url( $id ); $thumb_hash = digest( $thumb ); $main_before = digest( $main );
$snapshot = run_job( 'simulate', $settings );
check( 'completed' === $snapshot['job']['status'] && 1 === (int) $snapshot['stats']['errors'], 'Simulation par lots terminée malgré une image corrompue' );
check( $main_before === digest( $main ) && $thumb_hash === digest( $thumb ), 'Simulation sans modification des images' );

$jobs = new JobManager(); $one = $settings; $one['batch_size'] = 1; $job = $jobs->create( 'optimize', $one );
rejected( fn() => $jobs->create( 'optimize', $settings ), 'Création d’une seconde optimisation active refusée' );
$batch = new BatchProcessor();
while ( 'process' !== $jobs->get( $job['id'] )['phase'] ) { $batch->tick( $job['id'] ); }
$batch->tick( $job['id'] ); $jobs->control( $job['id'], 'pause' );
$paused = $jobs->snapshot( $job['id'] ); $batch->tick( $job['id'] );
check( $paused['stats'] === $jobs->snapshot( $job['id'] )['stats'], 'Pause : la file ne progresse pas' );
check( ( new JobManager() )->current()['id'] === $job['id'], 'Avancement disponible après recréation du contrôleur (rafraîchissement)' );
$jobs->control( $job['id'], 'resume' );
for ( $i = 0; $i < 50; $i++ ) { $snapshot = $batch->tick( $job['id'] ); if ( 'running' !== $snapshot['job']['status'] ) { break; } }
$meta = wp_get_attachment_metadata( $id );
check( 1920 === $meta['height'] && 'library.jpg' === $meta['original_image'], 'Métadonnées principales mises à jour, original_image conservé' );
check( 1920 === wp_get_attachment_metadata( $duplicate )['height'], 'Métadonnées de deux pièces jointes partageant le même fichier synchronisées' );
check( $url === wp_get_attachment_url( $id ) && is_file( PathGuard::resolve( $original ) ), 'URL et original conservés' );
check( $thumb_hash === digest( $thumb ) && 2200 === $meta['sizes']['large']['height'], 'Miniature exclue : fichier et métadonnées inchangés' );
check( 'SENDIX test' === $meta['image_meta']['credit'], 'Autres informations de métadonnées préservées' );
$include = $settings; $include['thumbnails'] = true;
run_job( 'optimize', $include ); $meta = wp_get_attachment_metadata( $id );
check( 1920 === $meta['sizes']['large']['height'] && 1920 === getimagesize( PathGuard::resolve( $thumb ) )[1], 'Miniature optionnelle : dimensions et métadonnées synchronisées' );

// Persist a prepared receipt, commit the replacement, then emulate a killed request before metadata.
$recover = fixture( 'recover.jpg', 2600, 2400 ); $recover_id = attach( $recover );
$job = $jobs->create( 'optimize', $settings );
while ( 'process' !== $jobs->get( $job['id'] )['phase'] ) { $batch->tick( $job['id'] ); }
$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path=%s', $job['id'], $recover ), ARRAY_A );
$processor->process( $recover, $settings, function ( $receipt ) use ( $item ) {
    global $wpdb; $wpdb->update( Installer::table( 'items' ), array( 'status' => 'working', 'receipt' => wp_json_encode( $receipt ) ), array( 'id' => $item['id'] ) );
} );
check( 2400 === wp_get_attachment_metadata( $recover_id )['height'], 'Interruption reproduite entre remplacement et métadonnées' );
for ( $i = 0; $i < 50; $i++ ) { $snapshot = $batch->tick( $job['id'] ); if ( 'running' !== $snapshot['job']['status'] ) break; }
check( 1920 === wp_get_attachment_metadata( $recover_id )['height'], 'Reprise : reçu confirmé et métadonnées réparées' );
$saved = $jobs->snapshot( $job['id'] )['stats']['saved']; $batch->tick( $job['id'] );
check( $saved === $jobs->snapshot( $job['id'] )['stats']['saved'], 'Requête rejouée : économies non comptées deux fois' );

$stop_file = fixture( 'stop-recover.jpg', 2600, 2400 ); $stop_id = attach( $stop_file );
$job = $jobs->create( 'optimize', $settings );
while ( 'process' !== $jobs->get( $job['id'] )['phase'] ) { $batch->tick( $job['id'] ); }
$stop_item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path=%s', $job['id'], $stop_file ), ARRAY_A );
$processor->process( $stop_file, $settings, function ( $receipt ) use ( $stop_item ) {
    global $wpdb; $wpdb->update( Installer::table( 'items' ), array( 'status' => 'working', 'receipt' => wp_json_encode( $receipt ) ), array( 'id' => $stop_item['id'] ) );
} );
$jobs->control( $job['id'], 'stop' );
check( 'stopped' === $jobs->get( $job['id'] )['status'] && 1920 === wp_get_attachment_metadata( $stop_id )['height'], 'Arrêt après interruption : métadonnées réconciliées avant fermeture de la file' );

$encoding = fixture( 'encoding-recover.jpg', 2500, 2400 ); $encoding_id = attach( $encoding );
$job = $jobs->create( 'optimize', $settings );
while ( 'process' !== $jobs->get( $job['id'] )['phase'] ) { $batch->tick( $job['id'] ); }
$encoding_item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path=%s', $job['id'], $encoding ), ARRAY_A );
$temporary = 'sio-tests/.sio-tmp-' . str_repeat( 'a', 32 ) . '.jpg';
file_put_contents( PathGuard::root() . '/' . $temporary, 'partial encoding' );
$wpdb->update( Installer::table( 'items' ), array( 'status' => 'working', 'receipt' => wp_json_encode( array( 'source_hash' => digest( $encoding ), 'temp' => $temporary ) ) ), array( 'id' => $encoding_item['id'] ) );
for ( $i = 0; $i < 50; $i++ ) { $snapshot = $batch->tick( $job['id'] ); if ( 'running' !== $snapshot['job']['status'] ) break; }
check( ! file_exists( PathGuard::root() . '/' . $temporary ) && 1920 === wp_get_attachment_metadata( $encoding_id )['height'], 'Interruption pendant encodage : temporaire nettoyé et fichier repris' );

$orphan = fixture( 'orphan.jpg', 2500, 2400 );
$edit_backup = fixture( 'edit-backup.jpg', 2400, 2300 );
update_post_meta( $id, '_wp_attachment_backup_sizes', array( 'full-orig' => array( 'file' => 'edit-backup.jpg', 'width' => 2400, 'height' => 2300 ) ) );
$orphan_settings = $settings; $orphan_settings['scope'] = 'orphans';
$snapshot = run_job( 'simulate', $orphan_settings );
check( (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path=%s', $snapshot['job']['id'], $orphan ) ), 'Inventaire séparé des fichiers non référencés' );
check( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d AND path=%s', $snapshot['job']['id'], $edit_backup ) ), 'Originaux de retouche WordPress protégés du mode orphelins' );

$auto = $settings; $auto['auto_upload'] = true; update_option( 'sio_settings', $auto, false );
$upload = fixture( 'auto.jpg', 2600, 2300 ); $full_path = PathGuard::resolve( $upload );
$data = array( 'file' => $full_path, 'url' => 'https://example.invalid/sio-tests/auto.jpg', 'type' => 'image/jpeg' );
check( $data === apply_filters( 'wp_handle_upload', $data, 'upload' ), 'Upload standard : données et URL inchangées' );
check( 1920 === getimagesize( $full_path )[1], 'Upload optimisé avant génération des miniatures' );
$uploaded_id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Upload test', 'post_status' => 'inherit' ), $full_path );
$generated = wp_generate_attachment_metadata( $uploaded_id, $full_path ); wp_update_attachment_metadata( $uploaded_id, $generated );
check( 1920 === $generated['height'] && ! empty( $generated['sizes'] ), 'WordPress génère normalement les miniatures de l’upload optimisé' );
update_option( 'sio_settings', Settings::defaults(), false );
$tested_editor = wp_get_image_editor( $full_path );
echo "\n$passed assertions passed, WordPress " . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', ' . get_class( $tested_editor ) . '. Database: ' . $wpdb->db_server_info() . ".\n";
