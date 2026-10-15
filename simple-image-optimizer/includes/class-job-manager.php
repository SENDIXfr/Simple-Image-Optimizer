<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class JobManager {
    public function current(): ?array {
        global $wpdb;
        $job = $wpdb->get_row( 'SELECT * FROM ' . Installer::table( 'jobs' ) . ' ORDER BY id DESC LIMIT 1', ARRAY_A );
        Installer::checkDatabase();
        return $job ? $this->decode( $job ) : null;
    }

    public function get( int $id ): array {
        global $wpdb;
        $job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'jobs' ) . ' WHERE id=%d', $id ), ARRAY_A );
        Installer::checkDatabase();
        if ( ! $job ) { throw new \RuntimeException( 'Traitement introuvable.', 404 ); }
        return $this->decode( $job );
    }

    private function decode( array $job ): array {
        $job['settings'] = json_decode( $job['settings'], true, 32, JSON_THROW_ON_ERROR );
        foreach ( array( 'id', 'cursor_id', 'max_id', 'scan_total', 'scanned' ) as $key ) { $job[ $key ] = (int) $job[ $key ]; }
        return $job;
    }

    /** Caller holds the global lock throughout mutations. */
    public function create( string $mode, array $settings ): array {
        global $wpdb;
        if ( ! in_array( $mode, array( 'analyze', 'simulate', 'optimize' ), true ) ) {
            throw new \RuntimeException( 'Action inconnue.', 400 );
        }
        $current = $this->current();
        if ( $current && in_array( $current['status'], array( 'running', 'paused' ), true ) ) {
            throw new \RuntimeException( 'Reprenez ou arrêtez le traitement existant avant d’en créer un autre.', 409 );
        }
        $max = (int) $wpdb->get_var( "SELECT COALESCE(MAX(ID),0) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type LIKE 'image/%'" );
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment' AND post_mime_type LIKE 'image/%%' AND ID<=%d", $max ) );
        $row = array( 'mode' => $mode, 'status' => 'running', 'phase' => 'library', 'settings' => wp_json_encode( $settings ),
            'max_id' => $max, 'scan_total' => $count, 'current_file' => '', 'created_at' => gmdate( 'Y-m-d H:i:s' ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
        if ( false === $wpdb->insert( Installer::table( 'jobs' ), $row ) ) { throw new \RuntimeException( 'Création de la file impossible. Vérifiez la base de données.' ); }
        $id = (int) $wpdb->insert_id;
        Logger::write( $id, 'info', '', 'Traitement créé : ' . $mode . ', périmètre ' . $settings['scope'] . '. Paramètres figés pour cette exécution.' );
        return $this->get( $id );
    }

    public function update( int $id, array $values ): void {
        global $wpdb;
        $values['updated_at'] = gmdate( 'Y-m-d H:i:s' );
        if ( false === $wpdb->update( Installer::table( 'jobs' ), $values, array( 'id' => $id ) ) ) {
            throw new \RuntimeException( 'Enregistrement de la progression impossible.' );
        }
    }

    public function control( int $id, string $action ): void {
        $job = $this->get( $id );
        if ( ! in_array( $job['status'], array( 'running', 'paused' ), true ) ) {
            throw new \RuntimeException( 'Ce traitement est terminé ou arrêté.', 409 );
        }
        $states = array( 'pause' => 'paused', 'resume' => 'running', 'stop' => 'stopped' );
        if ( ! isset( $states[ $action ] ) ) { throw new \RuntimeException( 'Commande invalide.', 400 ); }
        if ( 'stop' === $action ) { ( new BatchProcessor() )->reconcileBeforeStop( $job ); }
        $this->update( $id, array( 'status' => $states[ $action ] ) );
        Logger::write( $id, 'info', '', array( 'pause' => 'Traitement mis en pause.', 'resume' => 'Reprise du traitement.', 'stop' => 'Traitement arrêté. Les fichiers déjà traités sont conservés.' )[ $action ] );
    }

    public function snapshot( ?int $id = null ): array {
        global $wpdb;
        $job = $id ? $this->get( $id ) : $this->current();
        $totals = $wpdb->get_row( 'SELECT COALESCE(SUM(saved),0) AS saved, COALESCE(SUM(CASE WHEN saved>0 THEN 1 ELSE 0 END),0) AS changed, COALESCE(SUM(CASE WHEN level=\'error\' THEN 1 ELSE 0 END),0) AS errors FROM ' . Installer::table( 'logs' ), ARRAY_A );
        $backup_bytes = (int) $wpdb->get_var( 'SELECT COALESCE(SUM(bytes),0) FROM ' . Installer::table( 'backups' ) );
        $backups = $wpdb->get_results( 'SELECT id,path,bytes,created_at FROM ' . Installer::table( 'backups' ) . ' ORDER BY id DESC LIMIT 10', ARRAY_A ) ?: array();
        foreach ( $backups as &$backup ) {
            $backup['url'] = add_query_arg( array( 'action' => 'sio_backup', 'id' => (int) $backup['id'], '_wpnonce' => wp_create_nonce( 'sio_backup_' . (int) $backup['id'] ) ), admin_url( 'admin-post.php' ) );
        }
        unset( $backup );
        $out = array( 'job' => $job, 'totals' => $totals, 'backup_bytes' => $backup_bytes, 'backups' => $backups,
            'settings' => Settings::get(), 'logs' => array(), 'stats' => null );
        if ( $job ) {
            $out['stats'] = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status IN (\'done\',\'error\') THEN 1 ELSE 0 END),0) AS processed,
                COALESCE(SUM(eligible),0) AS eligible, COALESCE(SUM(bytes_before),0) AS bytes,
                COALESCE(SUM(estimate),0) AS estimate, COALESCE(SUM(saved),0) AS saved,
                COALESCE(SUM(CASE WHEN outcome=\'optimized\' THEN 1 ELSE 0 END),0) AS changed,
                COALESCE(SUM(CASE WHEN status=\'error\' THEN 1 ELSE 0 END),0) AS errors
                FROM ' . Installer::table( 'items' ) . ' WHERE job_id=%d', $job['id'] ), ARRAY_A );
            $out['logs'] = Logger::recent( $job['id'] );
            $out['download_url'] = add_query_arg( array( 'action' => 'sio_log', 'id' => $job['id'], '_wpnonce' => wp_create_nonce( 'sio_log_' . $job['id'] ) ), admin_url( 'admin-post.php' ) );
        }
        return $out;
    }
}
