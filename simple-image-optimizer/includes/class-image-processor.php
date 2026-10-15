<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class ImageProcessor {
    public function inspect( string $relative, array $settings ): array {
        return ( new ImageInspector() )->inspect( PathGuard::resolve( $relative ), $settings );
    }

    public function process( string $relative, array $settings, ?callable $prepare = null ): array {
        global $wpdb;
        $path = PathGuard::resolve( $relative );
        $info = $this->inspect( $relative, $settings );
        $result = array( 'outcome' => 'unchanged', 'saved' => 0, 'info' => $info, 'backup_id' => 0 );
        if ( ! $info['eligible'] ) { return $result; }
        $digest = hash_file( 'sha256', $path );
        if ( false === $digest ) { throw new \RuntimeException( 'Impossible de calculer l’empreinte de la source.' ); }
        $history = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'history' ) . ' WHERE path_hash=%s', hash( 'sha256', $relative ) ), ARRAY_A );
        if ( $history && hash_equals( $history['content_hash'], $digest ) && hash_equals( $history['settings_hash'], Settings::hash( $settings ) ) ) {
            $result['outcome'] = 'already_done';
            return $result;
        }
        if ( ! is_writable( $path ) || ! is_writable( dirname( $path ) ) ) {
            throw new \RuntimeException( 'Le fichier et son dossier doivent être inscriptibles par PHP-FPM.' );
        }
        $this->resources( $info, $settings, dirname( $path ) );
        $stat = stat( $path );
        $tmp = dirname( $path ) . '/.sio-tmp-' . bin2hex( random_bytes( 16 ) ) . '.' . strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
        $handle = @fopen( $tmp, 'xb' );
        if ( false === $handle ) {
            throw new \RuntimeException( 'Création du temporaire impossible (droits, quota ou espace disque).' );
        }
        fclose( $handle );
        register_shutdown_function( static function () use ( $tmp ) {
            // finally does not run on memory exhaustion; shutdown normally still does.
            if ( is_file( $tmp ) && ! is_link( $tmp ) ) { @unlink( $tmp ); }
        } );
        // Never allow another plugin's conversion filter to change this operation's format.
        $same_format = static function () { return array(); };
        add_filter( 'image_editor_output_format', $same_format, PHP_INT_MAX );
        set_error_handler( static function ( int $severity, string $message ) {
            if ( E_WARNING === $severity ) { throw new \RuntimeException( $message ); }
            return false;
        } );
        try {
            // Even a hard-killed encoder leaves a persisted temp path for the next request to clean.
            if ( $prepare ) { $prepare( array( 'source_hash' => $digest, 'temp' => PathGuard::relative( $tmp ) ) ); }
            $editor = wp_get_image_editor( $path );
            $this->check( $editor );
            $this->orient( $editor, $info['orientation'] );
            $this->check( $editor->resize( $info['target_width'], $info['target_height'], false ) );
            if ( in_array( $info['mime'], array( 'image/jpeg', 'image/webp' ), true ) ) {
                $this->check( $editor->set_quality( $settings['quality'] ) );
            }
            $saved = $editor->save( $tmp, $info['mime'] );
            $this->check( $saved );
            unset( $editor );
            if ( wp_normalize_path( $saved['path'] ) !== $tmp ) {
                throw new \RuntimeException( 'L’éditeur a changé le chemin de sortie ; remplacement refusé.' );
            }
            clearstatcache( true, $tmp );
            $valid = ( new ImageInspector() )->inspect( $tmp, $settings );
            if ( $valid['mime'] !== $info['mime'] || $valid['orientation'] !== 1 ||
                $valid['raw_width'] !== $info['target_width'] || $valid['raw_height'] !== $info['target_height'] ) {
                throw new \RuntimeException( 'Format, orientation ou dimensions de sortie incorrects.' );
            }
            $validation = wp_get_image_editor( $tmp );
            $this->check( $validation );
            unset( $validation );
            if ( $valid['bytes'] >= $info['bytes'] ) {
                $result['outcome'] = 'no_gain';
                $this->remember( $relative, $digest, $settings, 'no_gain' );
                return $result;
            }
            $this->permissions( $tmp, $stat );
            $sync = @fopen( $tmp, 'r+b' );
            if ( false === $sync ) { throw new \RuntimeException( 'Vérification de l’écriture impossible.' ); }
            try {
                if ( function_exists( 'fsync' ) && ! fsync( $sync ) ) { throw new \RuntimeException( 'Synchronisation disque impossible.' ); }
            } finally { fclose( $sync ); }
            if ( $settings['backup'] ) {
                $result['backup_id'] = ( new BackupStore() )->create( $relative, $digest );
            }
            $receipt = array( 'source_hash' => $digest, 'content_hash' => hash_file( 'sha256', $tmp ),
                'width' => $valid['raw_width'], 'height' => $valid['raw_height'], 'mime' => $valid['mime'],
                'bytes_before' => $info['bytes'], 'bytes_after' => $valid['bytes'],
                'saved' => $info['bytes'] - $valid['bytes'], 'backup_id' => $result['backup_id'], 'temp' => PathGuard::relative( $tmp ) );
            if ( $prepare ) { $prepare( $receipt ); }
            // Detect competing editors, changed paths and symlink substitution immediately before commit.
            if ( PathGuard::resolve( $relative ) !== $path || ! hash_equals( $digest, (string) hash_file( 'sha256', $path ) ) ) {
                throw new \RuntimeException( 'La source a changé pendant l’encodage. Original conservé.' );
            }
            if ( ! @rename( $tmp, $path ) ) {
                throw new \RuntimeException( 'Remplacement atomique impossible (permissions, quota ou verrou système). Original conservé.' );
            }
            clearstatcache( true, $path );
            $result['outcome'] = 'optimized';
            $result['saved'] = $receipt['saved'];
            $result['receipt'] = $receipt;
            $this->remember( $relative, $receipt['content_hash'], $settings, 'optimized' );
            return $result;
        } finally {
            restore_error_handler();
            remove_filter( 'image_editor_output_format', $same_format, PHP_INT_MAX );
            if ( is_file( $tmp ) && ! is_link( $tmp ) ) { @unlink( $tmp ); }
        }
    }

    public function remember( string $relative, string $digest, array $settings, string $outcome ): void {
        global $wpdb;
        if ( false === $wpdb->replace( Installer::table( 'history' ), array( 'path_hash' => hash( 'sha256', $relative ),
            'content_hash' => $digest, 'settings_hash' => Settings::hash( $settings ), 'outcome' => $outcome, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
            throw new \RuntimeException( 'Enregistrement de l’empreinte impossible. Reprise nécessaire.' );
        }
    }

    private function check( $value ): void {
        if ( is_wp_error( $value ) ) { throw new \RuntimeException( $value->get_error_message() ); }
        if ( false === $value || null === $value ) { throw new \RuntimeException( 'L’éditeur d’image a échoué.' ); }
    }

    private function orient( $editor, int $orientation ): void {
        $result = true;
        switch ( $orientation ) {
            case 2: $result = $editor->flip( false, true ); break;
            case 3: $result = $editor->flip( true, true ); break;
            case 4: $result = $editor->flip( true, false ); break;
            case 5:
            case 7:
                $this->check( $editor->rotate( 90 ) );
                $result = $editor->flip( 5 === $orientation, 7 === $orientation );
                break;
            case 6: $result = $editor->rotate( 270 ); break;
            case 8: $result = $editor->rotate( 90 ); break;
        }
        $this->check( $result );
    }

    private function resources( array $info, array $settings, string $directory ): void {
        $pixels = (float) $info['raw_width'] * $info['raw_height'];
        if ( $pixels > 100000000 ) { throw new \RuntimeException( 'Image supérieure à 100 mégapixels : traitement prudent refusé.' ); }
        $limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
        $needed = (int) ( $pixels * 8 + (float) $info['target_width'] * $info['target_height'] * 8 + $info['bytes'] * 2 + 16777216 );
        if ( $limit > 0 && memory_get_usage( true ) + $needed > $limit ) {
            throw new \RuntimeException( 'Mémoire disponible insuffisante pour décoder cette image en sécurité. Augmentez memory_limit ou réduisez la source hors ligne.' );
        }
        $free = @disk_free_space( $directory );
        $reserve = $info['bytes'] * ( $settings['backup'] ? 3 : 2 ) + 10485760;
        if ( false !== $free && $free < $reserve ) {
            throw new \RuntimeException( 'Espace disque disponible insuffisant pour le temporaire et la sauvegarde.' );
        }
    }

    private function permissions( string $temp, array $stat ): void {
        if ( ! @chmod( $temp, $stat['mode'] & 0777 ) ) {
            throw new \RuntimeException( 'Impossible de conserver les permissions de la source.' );
        }
        if ( DIRECTORY_SEPARATOR !== '\\' ) {
            if ( fileowner( $temp ) !== $stat['uid'] && ( ! @chown( $temp, $stat['uid'] ) || fileowner( $temp ) !== $stat['uid'] ) ) {
                throw new \RuntimeException( 'Impossible de conserver le propriétaire PHP-FPM. Original conservé.' );
            }
            if ( filegroup( $temp ) !== $stat['gid'] && ( ! @chgrp( $temp, $stat['gid'] ) || filegroup( $temp ) !== $stat['gid'] ) ) {
                throw new \RuntimeException( 'Impossible de conserver le groupe de la source. Original conservé.' );
            }
        }
    }
}
