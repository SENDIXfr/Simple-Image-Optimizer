<?php
namespace Sendix\ImageOptimizer;

defined( 'ABSPATH' ) || exit;

final class Installer {
    public static function checkDatabase(): void {
        global $wpdb;
        if ( ! empty( $wpdb->last_error ) ) { throw new \RuntimeException( 'Lecture de la base de données impossible. La progression est conservée ; vérifiez la connexion et le quota de la base.' ); }
    }

    public static function table( string $suffix ): string {
        global $wpdb;
        return $wpdb->prefix . 'sio_' . $suffix;
    }

    public static function activate( bool $network_wide = false ): void {
        // Each site owns its uploads, settings, queue and lock. Explicit per-site activation.
        if ( $network_wide && is_multisite() ) {
            wp_die( esc_html__( 'Activez Simple Image Optimizer séparément sur chaque site du réseau.', 'simple-image-optimizer' ) );
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $schemas = array(
            'jobs' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                mode varchar(16) NOT NULL,
                status varchar(16) NOT NULL,
                phase varchar(16) NOT NULL,
                settings longtext NOT NULL,
                cursor_id bigint(20) unsigned NOT NULL DEFAULT 0,
                max_id bigint(20) unsigned NOT NULL DEFAULT 0,
                scan_total bigint(20) unsigned NOT NULL DEFAULT 0,
                scanned bigint(20) unsigned NOT NULL DEFAULT 0,
                current_file text NOT NULL,
                created_at datetime NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (id)",
            'items' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                job_id bigint(20) unsigned NOT NULL,
                path_hash char(64) NOT NULL,
                path text NOT NULL,
                status varchar(16) NOT NULL DEFAULT 'pending',
                outcome varchar(24) NOT NULL DEFAULT '',
                eligible tinyint NOT NULL DEFAULT 0,
                bytes_before bigint(20) unsigned NOT NULL DEFAULT 0,
                estimate bigint(20) unsigned NOT NULL DEFAULT 0,
                saved bigint(20) unsigned NOT NULL DEFAULT 0,
                receipt longtext NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY job_path (job_id,path_hash),
                KEY queue (job_id,status,id)",
            'refs' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                job_id bigint(20) unsigned NOT NULL,
                path_hash char(64) NOT NULL,
                attachment_id bigint(20) unsigned NOT NULL,
                role varchar(24) NOT NULL,
                size_name varchar(191) NOT NULL DEFAULT '',
                PRIMARY KEY  (id),
                UNIQUE KEY reference_key (job_id,path_hash,attachment_id,role,size_name),
                KEY by_path (job_id,path_hash)",
            'dirs' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                job_id bigint(20) unsigned NOT NULL,
                path text NOT NULL,
                path_hash char(64) NOT NULL,
                position bigint(20) unsigned NOT NULL DEFAULT 0,
                done tinyint NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                UNIQUE KEY directory_path (job_id,path_hash),
                KEY pending (job_id,done,id)",
            'logs' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                job_id bigint(20) unsigned NOT NULL DEFAULT 0,
                event_key varchar(100) NOT NULL,
                level varchar(16) NOT NULL,
                path text NOT NULL,
                message text NOT NULL,
                saved bigint(20) unsigned NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY event_key (event_key),
                KEY job_log (job_id,id)",
            'history' => "path_hash char(64) NOT NULL,
                content_hash char(64) NOT NULL,
                settings_hash char(64) NOT NULL,
                outcome varchar(24) NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (path_hash)",
            'backups' => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                token char(64) NOT NULL,
                path text NOT NULL,
                bytes bigint(20) unsigned NOT NULL,
                content_hash char(64) NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY token (token)",
        );
        foreach ( $schemas as $name => $body ) {
            dbDelta( 'CREATE TABLE ' . self::table( $name ) . " (\n$body\n) $charset;" );
        }
        add_option( 'sio_settings', Settings::defaults(), '', false );
        try {
            PathGuard::initialize();
            delete_option( 'sio_setup_error' );
        } catch ( \Throwable $e ) {
            update_option( 'sio_setup_error', $e->getMessage(), false );
        }
        update_option( 'sio_schema_version', SIO_VERSION, false );
    }
}
