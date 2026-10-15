<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class ImageScanner {
    private JobManager $jobs;

    public function __construct() { $this->jobs = new JobManager(); }

    public function step( array $job, float $deadline ): void {
        if ( 'library' === $job['phase'] ) { $this->library( $job, $deadline ); }
        elseif ( 'orphans' === $job['phase'] ) { $this->orphans( $job, $deadline ); }
    }

    private function library( array $job, float $deadline ): void {
        global $wpdb;
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type LIKE 'image/%%' AND ID>%d AND ID<=%d ORDER BY ID LIMIT 50", $job['cursor_id'], $job['max_id'] ) );
        foreach ( $ids as $id ) {
            $id = (int) $id;
            try { $this->attachment( $job, $id ); }
            catch ( \Throwable $e ) { Logger::write( $job['id'], 'error', '', 'Pièce jointe #' . $id . ' : ' . $e->getMessage(), 0, 'scan:' . $job['id'] . ':' . $id ); }
            $job['scanned']++;
            $this->jobs->update( $job['id'], array( 'cursor_id' => $id, 'scanned' => $job['scanned'] ) );
            if ( microtime( true ) >= $deadline ) { return; }
        }
        if ( count( $ids ) < 50 ) {
            $next = 'orphans' === $job['settings']['scope'] ? 'orphans' : 'process';
            if ( 'orphans' === $next ) { $this->directory( $job['id'], '' ); }
            $this->jobs->update( $job['id'], array( 'phase' => $next, 'current_file' => '' ) );
        }
    }

    private function attachment( array $job, int $id ): void {
        $file = get_attached_file( $id, true );
        if ( ! is_string( $file ) || '' === $file ) { return; }
        $relative = PathGuard::relative( $file );
        $meta = wp_get_attachment_metadata( $id );
        $meta = is_array( $meta ) ? $meta : array();
        $select = 'library' === $job['settings']['scope'];
        $this->reference( $job['id'], $relative, $id, 'main', '', $select );
        $dir = dirname( $relative );
        $dir = '.' === $dir ? '' : $dir . '/';
        if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
            $this->reference( $job['id'], $dir . $meta['original_image'], $id, 'original', '', $select );
        }
        foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
            if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
                $this->reference( $job['id'], $dir . $size['file'], $id, 'thumbnail', (string) $name, $select && $job['settings']['thumbnails'] );
                // Alternative formats maintained by other plugins must not be considered orphaned.
                foreach ( (array) ( $size['sources'] ?? array() ) as $source ) {
                    if ( is_array( $source ) && ! empty( $source['file'] ) && is_string( $source['file'] ) ) {
                        $this->reference( $job['id'], $dir . $source['file'], $id, 'protected', '', false );
                    }
                }
            }
        }
        foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
            if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
                $this->reference( $job['id'], $dir . $size['file'], $id, 'edit_backup', '', false );
            }
        }
    }

    private function reference( int $job, string $path, int $attachment, string $role, string $size, bool $selected ): void {
        global $wpdb;
        $path = PathGuard::clean( $path );
        if ( PathGuard::reserved( $path ) ) { return; }
        $ok = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Installer::table( 'refs' ) . ' (job_id,path_hash,attachment_id,role,size_name) VALUES (%d,%s,%d,%s,%s)', $job, hash( 'sha256', $path ), $attachment, $role, $size ) );
        if ( false === $ok ) { throw new \RuntimeException( 'Indexation des références impossible.' ); }
        if ( $selected ) { $this->enqueue( $job, $path ); }
    }

    private function enqueue( int $job, string $path ): void {
        global $wpdb;
        if ( ! preg_match( '/\.(jpe?g|jpe|png|webp)$/i', $path ) ) { return; }
        if ( false === $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Installer::table( 'items' ) . ' (job_id,path_hash,path,receipt) VALUES (%d,%s,%s,%s)', $job, hash( 'sha256', $path ), $path, '' ) ) ) {
            throw new \RuntimeException( 'Écriture de la file impossible.' );
        }
    }

    private function directory( int $job, string $path ): void {
        global $wpdb;
        if ( false === $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . Installer::table( 'dirs' ) . ' (job_id,path,path_hash) VALUES (%d,%s,%s)', $job, $path, hash( 'sha256', $path ) ) ) ) {
            throw new \RuntimeException( 'Écriture de la file des dossiers impossible.' );
        }
    }

    private function orphans( array $job, float $deadline ): void {
        global $wpdb;
        $dir = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'dirs' ) . ' WHERE job_id=%d AND done=0 ORDER BY id LIMIT 1', $job['id'] ), ARRAY_A );
        Installer::checkDatabase();
        if ( ! $dir ) { $this->jobs->update( $job['id'], array( 'phase' => 'process', 'current_file' => '' ) ); return; }
        $absolute = '' === $dir['path'] ? PathGuard::root() : PathGuard::resolve( $dir['path'] );
        $handle = @opendir( $absolute );
        if ( false === $handle ) {
            Logger::write( $job['id'], 'error', $dir['path'], 'Lecture du dossier impossible.' );
            $wpdb->update( Installer::table( 'dirs' ), array( 'done' => 1 ), array( 'id' => $dir['id'] ) );
            return;
        }
        try {
            // Only the current directory is reopened. The directory frontier and entry offset are persisted.
            $position = 0;
            while ( $position < (int) $dir['position'] && false !== readdir( $handle ) ) { $position++; }
            $read = 0;
            while ( false !== ( $entry = readdir( $handle ) ) ) {
                $position++;
                if ( ! in_array( $entry, array( '.', '..' ), true ) ) {
                    $relative = ( '' === $dir['path'] ? '' : $dir['path'] . '/' ) . $entry;
                    $path = $absolute . '/' . $entry;
                    if ( ! is_link( $path ) && ! PathGuard::reserved( $relative ) ) {
                        if ( is_dir( $path ) ) { $this->directory( $job['id'], $relative ); }
                        elseif ( is_file( $path ) && preg_match( '/\.(jpe?g|jpe|png|webp)$/i', $entry ) && ! $this->referenced( $job['id'], $relative ) ) {
                            $this->enqueue( $job['id'], $relative );
                        }
                    }
                }
                if ( false === $wpdb->update( Installer::table( 'dirs' ), array( 'position' => $position ), array( 'id' => $dir['id'] ) ) ) {
                    throw new \RuntimeException( 'Progression du dossier non enregistrée.' );
                }
                if ( ++$read >= 150 || microtime( true ) >= $deadline ) { return; }
            }
            $wpdb->update( Installer::table( 'dirs' ), array( 'done' => 1 ), array( 'id' => $dir['id'] ) );
        } finally { closedir( $handle ); }
    }

    public function referenced( int $job, string $relative ): bool {
        global $wpdb;
        $indexed = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::table( 'refs' ) . ' WHERE job_id=%d AND path_hash=%s LIMIT 1', $job, hash( 'sha256', $relative ) ) );
        Installer::checkDatabase();
        if ( $indexed ) { return true; }
        // Conservative live check protects uploads added since the inventory snapshot, and plugin metadata.
        $like = '%' . $wpdb->esc_like( wp_basename( $relative ) ) . '%';
        $live = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE
            (meta_key='_wp_attached_file' AND meta_value=%s) OR
            (meta_key IN ('_wp_attachment_metadata','_wp_attachment_backup_sizes') AND meta_value LIKE %s) LIMIT 1", $relative, $like ) );
        Installer::checkDatabase();
        return (bool) $live;
    }
}
