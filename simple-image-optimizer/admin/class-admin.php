<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class Admin {
    public function register(): void {
        add_action( 'admin_menu', array( $this, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
        add_action( 'wp_ajax_sio_request', array( $this, 'ajax' ) );
        add_action( 'admin_post_sio_log', array( $this, 'downloadLog' ) );
        add_action( 'admin_post_sio_backup', array( $this, 'downloadBackup' ) );
    }

    public function menu(): void {
        add_management_page( 'Simple Image Optimizer', 'Simple Image Optimizer', 'manage_options', 'simple-image-optimizer', array( $this, 'page' ) );
    }

    public function assets( string $hook ): void {
        if ( 'tools_page_simple-image-optimizer' !== $hook ) { return; }
        wp_enqueue_style( 'sio-admin', plugins_url( 'admin/css/admin.css', SIO_FILE ), array(), SIO_VERSION );
        wp_enqueue_script( 'sio-admin', plugins_url( 'admin/js/admin.js', SIO_FILE ), array( 'wp-i18n' ), SIO_VERSION, true );
        wp_localize_script( 'sio-admin', 'sioConfig', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'sio_request' ), 'initial' => ( new JobManager() )->snapshot() ) );
        wp_set_script_translations( 'sio-admin', 'simple-image-optimizer', SIO_DIR . 'languages' );
    }

    public function page(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé.', '', array( 'response' => 403 ) ); }
        $settings = Settings::get();
        $environment = array( 'Imagick' => class_exists( 'Imagick' ), 'GD' => extension_loaded( 'gd' ), 'OpenSSL (sauvegardes)' => function_exists( 'openssl_encrypt' ) );
        $image_count = array_sum( (array) wp_count_attachments( 'image' ) );
        require SIO_DIR . 'admin/views/dashboard.php';
    }

    public function ajax(): void {
        $level = ob_get_level();
        ob_start();
        $answered = false;
        // Convert PHP fatals into JSON when PHP still has control. A proxy/WAF timeout is handled by the client.
        $reserve = str_repeat( 'x', 262144 );
        register_shutdown_function( static function () use ( &$answered, &$reserve, $level ) {
            $reserve = null;
            $error = error_get_last();
            if ( ! $answered && $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
                while ( ob_get_level() > $level ) { ob_end_clean(); }
                if ( ! headers_sent() ) {
                    status_header( 500 );
                    header( 'Content-Type: application/json; charset=utf-8' );
                }
                echo wp_json_encode( array( 'success' => false, 'data' => array( 'message' => 'PHP a interrompu le lot (mémoire ou durée maximale). La progression enregistrée est conservée. Vérifiez le journal PHP puis reprenez.' ) ) );
            }
        } );
        $lock = new Lock();
        try {
            if ( ! current_user_can( 'manage_options' ) ) { throw new \RuntimeException( 'Accès administrateur requis.', 403 ); }
            if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { throw new \RuntimeException( 'Requête POST requise.', 405 ); }
            $nonce = $_POST['nonce'] ?? '';
            if ( ! is_string( $nonce ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'sio_request' ) ) {
                throw new \RuntimeException( 'Votre session a expiré. Actualisez cette page : la progression est conservée.', 403 );
            }
            $command = isset( $_POST['command'] ) && is_string( $_POST['command'] ) ? sanitize_key( $_POST['command'] ) : '';
            $jobs = new JobManager();
            if ( 'status' === $command ) {
                $result = $jobs->snapshot();
            } else {
                $lock->acquire();
                if ( 'settings' === $command || 'start' === $command ) {
                    $raw = $_POST['settings'] ?? '';
                    if ( ! is_string( $raw ) ) { throw new \RuntimeException( 'Paramètres invalides.', 400 ); }
                    $input = json_decode( wp_unslash( $raw ), true, 16, JSON_THROW_ON_ERROR );
                    if ( ! is_array( $input ) ) { throw new \RuntimeException( 'Paramètres invalides.', 400 ); }
                    $settings = Settings::sanitize( $input );
                    if ( 'settings' === $command ) {
                        update_option( 'sio_settings', $settings, false );
                        $result = $jobs->snapshot();
                    } else {
                        $mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : '';
                        $job = $jobs->create( $mode, $settings );
                        update_option( 'sio_settings', $settings, false );
                        $result = $jobs->snapshot( $job['id'] );
                    }
                } elseif ( in_array( $command, array( 'tick', 'pause', 'resume', 'stop' ), true ) ) {
                    $raw_id = $_POST['job_id'] ?? 0;
                    $id = is_scalar( $raw_id ) ? absint( $raw_id ) : 0;
                    $current = $jobs->current();
                    if ( ! $current || $id !== $current['id'] ) { throw new \RuntimeException( 'Le traitement actif a changé. Actualisez son état.', 409 ); }
                    if ( 'tick' === $command ) { $result = ( new BatchProcessor() )->tick( $id ); }
                    else { $jobs->control( $id, $command ); $result = $jobs->snapshot( $id ); }
                } else { throw new \RuntimeException( 'Commande inconnue.', 400 ); }
                $lock->release();
            }
            $answered = true;
            while ( ob_get_level() > $level ) { ob_end_clean(); }
            wp_send_json_success( $result );
        } catch ( \Throwable $e ) {
            $lock->release();
            $answered = true;
            while ( ob_get_level() > $level ) { ob_end_clean(); }
            $code = in_array( $e->getCode(), array( 400, 403, 404, 405, 409 ), true ) ? $e->getCode() : 500;
            wp_send_json_error( array( 'message' => Logger::redact( $e->getMessage() ) ), $code );
        }
    }

    private function authorizeDownload( string $type ): int {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Accès refusé.', '', array( 'response' => 403 ) ); }
        $raw = $_GET['id'] ?? 0;
        $id = is_scalar( $raw ) ? absint( $raw ) : 0;
        check_admin_referer( 'sio_' . $type . '_' . $id );
        return $id;
    }

    public function downloadLog(): void {
        global $wpdb;
        $id = $this->authorizeDownload( 'log' );
        nocache_headers();
        header( 'Content-Type: application/x-ndjson; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="simple-image-optimizer-' . $id . '.jsonl"' );
        header( 'X-Content-Type-Options: nosniff' );
        $cursor = 0;
        do {
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,created_at,level,path,message,saved FROM ' . Installer::table( 'logs' ) . ' WHERE job_id=%d AND id>%d ORDER BY id LIMIT 200', $id, $cursor ), ARRAY_A );
            foreach ( $rows as $row ) {
                echo wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n";
                $cursor = (int) $row['id'];
            }
        } while ( count( $rows ) === 200 );
        exit;
    }

    public function downloadBackup(): void {
        global $wpdb;
        $id = $this->authorizeDownload( 'backup' );
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Installer::table( 'backups' ) . ' WHERE id=%d', $id ), ARRAY_A );
        if ( ! $row ) { wp_die( 'Sauvegarde introuvable.', '', array( 'response' => 404 ) ); }
        $store = new BackupStore();
        try { $store->read( $row, static function () {} ); }
        catch ( \Throwable $e ) { wp_die( esc_html( Logger::redact( $e->getMessage() ) ), '', array( 'response' => 500 ) ); }
        nocache_headers();
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( wp_basename( $row['path'] ) ) . '"' );
        header( 'Content-Length: ' . (int) $row['bytes'] );
        header( 'X-Content-Type-Options: nosniff' );
        $store->read( $row, static function ( string $chunk ) { echo $chunk; } );
        exit;
    }
}
