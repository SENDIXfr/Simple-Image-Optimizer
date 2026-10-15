<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class BatchProcessor {
    public function reconcileBeforeStop( array $job ): void {
        global $wpdb;
        $items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'items' ) . " WHERE job_id=%d AND status='working' AND receipt<>''", $job['id'] ), ARRAY_A );
        foreach ( $items as $item ) {
            $receipt = json_decode( $item['receipt'], true, 32, JSON_THROW_ON_ERROR );
            $hash = (string) hash_file( 'sha256', PathGuard::resolve( $item['path'] ) );
            if ( ! empty( $receipt['content_hash'] ) && hash_equals( $receipt['content_hash'], $hash ) ) {
                $this->finalizeReceipt( $job, $item, $receipt );
            } elseif ( hash_equals( $receipt['source_hash'], $hash ) ) {
                $this->cleanTemp( $receipt );
                $this->saveItem( (int) $item['id'], array( 'status' => 'pending', 'receipt' => '' ) );
            } else {
                throw new \RuntimeException( 'Vérifiez le fichier interrompu avant d’arrêter : ' . $item['path'] );
            }
        }
    }

    public function tick( int $id ): array {
        global $wpdb;
        $jobs = new JobManager();
        $job = $jobs->get( $id );
        if ( 'running' !== $job['status'] ) { return $jobs->snapshot( $id ); }
        $seconds = (int) ini_get( 'max_execution_time' );
        $budget = $seconds > 0 ? min( 12, max( 1, $seconds - 5 ) ) : 12;
        $deadline = microtime( true ) + $budget;
        if ( 'process' !== $job['phase'] ) {
            ( new ImageScanner() )->step( $job, $deadline );
            return $jobs->snapshot( $id );
        }
        $items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'items' ) . " WHERE job_id=%d AND status IN ('pending','working') ORDER BY id LIMIT %d", $id, $job['settings']['batch_size'] ), ARRAY_A );
        Installer::checkDatabase();
        foreach ( $items as $item ) {
            $jobs->update( $id, array( 'current_file' => $item['path'] ) );
            $this->item( $job, $item );
            if ( 'running' !== $jobs->get( $id )['status'] || microtime( true ) >= $deadline ) { break; }
        }
        $left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::table( 'items' ) . " WHERE job_id=%d AND status IN ('pending','working')", $id ) );
        Installer::checkDatabase();
        if ( 0 === $left && 'running' === $jobs->get( $id )['status'] ) {
            $jobs->update( $id, array( 'status' => 'completed', 'current_file' => '' ) );
            Logger::write( $id, 'info', '', 'Traitement terminé.', 0, 'complete:' . $id );
        }
        return $jobs->snapshot( $id );
    }

    private function item( array $job, array $item ): void {
        global $wpdb;
        $processor = new ImageProcessor();
        $receipt = '' !== $item['receipt'] ? json_decode( $item['receipt'], true, 32, JSON_THROW_ON_ERROR ) : null;
        $committed = false;
        try {
            if ( 'orphans' === $job['settings']['scope'] && ( new ImageScanner() )->referenced( $job['id'], $item['path'] ) ) {
                $this->finish( $job, $item, 'referenced', 0, 'Fichier désormais référencé : ignoré.' ); return;
            }
            if ( $receipt ) {
                $path = PathGuard::resolve( $item['path'] );
                $digest = (string) hash_file( 'sha256', $path );
                if ( ! empty( $receipt['content_hash'] ) && hash_equals( $receipt['content_hash'], $digest ) ) {
                    $committed = true;
                    $this->finalizeReceipt( $job, $item, $receipt ); return;
                }
                if ( ! hash_equals( $receipt['source_hash'], $digest ) ) {
                    throw new \RuntimeException( 'La source diffère du reçu d’interruption : vérification manuelle nécessaire.' );
                }
                $this->cleanTemp( $receipt );
                $receipt = null;
            }
            $info = $processor->inspect( $item['path'], $job['settings'] );
            $this->saveItem( (int) $item['id'], array( 'status' => 'working', 'eligible' => (int) $info['eligible'], 'bytes_before' => $info['bytes'], 'estimate' => $info['estimate'], 'receipt' => '' ) );
            if ( 'optimize' !== $job['mode'] ) {
                $this->finish( $job, $item, $info['eligible'] ? 'candidate' : 'unchanged', 0,
                    $info['eligible'] ? sprintf( 'Simulation : %d × %d → %d × %d px ; aucun fichier modifié.', $info['width'], $info['height'], $info['target_width'], $info['target_height'] ) : 'Dimensions conformes : image conservée.' );
                return;
            }
            $result = $processor->process( $item['path'], $job['settings'], function ( array $prepared ) use ( $item, &$receipt ) {
                $this->saveItem( (int) $item['id'], array( 'receipt' => wp_json_encode( $prepared ) ) );
                $receipt = $prepared;
            } );
            if ( 'optimized' === $result['outcome'] ) {
                $committed = true;
                $this->finalizeReceipt( $job, $item, $result['receipt'] );
            } else {
                $messages = array( 'unchanged' => 'Dimensions conformes : image conservée.', 'no_gain' => 'Le résultat est plus lourd ou identique : original conservé.', 'already_done' => 'Fichier déjà examiné avec ces paramètres : conservé.' );
                $this->finish( $job, $item, $result['outcome'], 0, $messages[ $result['outcome'] ] );
            }
        } catch ( \Throwable $e ) {
            // A fatal/timeout between rename and metadata is reconciled from the prepared receipt next time.
            if ( $receipt && ! empty( $receipt['content_hash'] ) && ! $committed ) {
                try { $committed = hash_equals( $receipt['content_hash'], (string) hash_file( 'sha256', PathGuard::resolve( $item['path'] ) ) ); }
                catch ( \Throwable $ignored ) { /* Preserve receipt if disk state cannot be confirmed. */ $committed = true; }
            }
            if ( $committed ) {
                ( new JobManager() )->update( $job['id'], array( 'status' => 'paused' ) );
                Logger::write( $job['id'], 'error', $item['path'], 'Reprise nécessaire pour confirmer les métadonnées : ' . $e->getMessage() );
            } else {
                $animated = str_contains( $e->getMessage(), 'animé' );
                $this->saveItem( (int) $item['id'], array( 'status' => $animated ? 'done' : 'error', 'outcome' => $animated ? 'animated' : 'error', 'receipt' => '' ) );
                Logger::write( $job['id'], $animated ? 'warning' : 'error', $item['path'], $e->getMessage(), 0, 'item:' . $item['id'] );
            }
        }
    }

    private function finalizeReceipt( array $job, array $item, array $receipt ): void {
        ( new MetadataUpdater() )->sync( $job['id'], $item['path'], $receipt );
        ( new ImageProcessor() )->remember( $item['path'], $receipt['content_hash'], $job['settings'], 'optimized' );
        $this->cleanTemp( $receipt );
        $this->saveItem( (int) $item['id'], array( 'bytes_before' => $receipt['bytes_before'], 'eligible' => 1 ) );
        $this->finish( $job, $item, 'optimized', (int) $receipt['saved'],
            sprintf( 'Optimisée : %d × %d px, %s économisés.%s', $receipt['width'], $receipt['height'], size_format( $receipt['saved'] ), $receipt['backup_id'] ? ' Sauvegarde #' . $receipt['backup_id'] . '.' : '' ) );
    }

    private function cleanTemp( array $receipt ): void {
        if ( empty( $receipt['temp'] ) || ! preg_match( '~(^|/)\.sio-tmp-[a-f0-9]{32}\.(jpe?g|jpe|png|webp)$~i', $receipt['temp'] ) ) { return; }
        try { $temp = PathGuard::resolve( $receipt['temp'], true ); }
        catch ( \Throwable $e ) { return; }
        if ( is_file( $temp ) ) { @unlink( $temp ); }
    }

    private function finish( array $job, array $item, string $outcome, int $saved, string $message ): void {
        // Unique log event + per-item totals make a retried request idempotent.
        Logger::write( $job['id'], 'info', $item['path'], $message, $saved, 'item:' . $item['id'] );
        $this->saveItem( (int) $item['id'], array( 'status' => 'done', 'outcome' => $outcome, 'saved' => $saved, 'receipt' => '' ) );
    }

    private function saveItem( int $id, array $values ): void {
        global $wpdb;
        if ( false === $wpdb->update( Installer::table( 'items' ), $values, array( 'id' => $id ) ) ) {
            throw new \RuntimeException( 'Enregistrement du fichier en cours impossible.' );
        }
    }
}
