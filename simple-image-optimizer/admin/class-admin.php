<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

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
		add_management_page( __( 'Simple Image Optimizer', 'simple-image-optimizer' ), __( 'Simple Image Optimizer', 'simple-image-optimizer' ), 'manage_options', 'simple-image-optimizer', array( $this, 'page' ) );
	}

	public function assets( string $hook ): void {
		if ( 'tools_page_simple-image-optimizer' !== $hook ) {
			return; }
		wp_enqueue_style( 'sio-admin', plugins_url( 'admin/css/admin.css', SENDIX_SIO_FILE ), array(), SENDIX_SIO_VERSION );
		wp_enqueue_script( 'sio-admin', plugins_url( 'admin/js/optimizer.js', SENDIX_SIO_FILE ), array( 'wp-i18n' ), SENDIX_SIO_VERSION, true );
		wp_localize_script(
			'sio-admin',
			'sioConfig',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'sio_request' ),
				'initial'     => ( new JobManager() )->snapshot(),
				'environment' => Environment::report(),
			)
		);
		wp_set_script_translations( 'sio-admin', 'simple-image-optimizer', SENDIX_SIO_DIR . 'languages' );
	}

	public function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'simple-image-optimizer' ), '', array( 'response' => 403 ) ); }
		$sendix_sio_settings    = Settings::get();
		$sendix_sio_environment = Environment::report();
		$sendix_sio_image_count = array_sum( (array) wp_count_attachments( 'image' ) );
		require SENDIX_SIO_DIR . 'admin/views/dashboard.php';
	}

	public function ajax(): void {
		$level = ob_get_level();
		ob_start();
		$answered = false;
		// Convert PHP fatals into JSON when PHP still has control. A proxy/WAF timeout is handled by the client.
		$reserve = str_repeat( 'x', 262144 );
		register_shutdown_function(
			static function () use ( &$answered, &$reserve, $level ) {
				$reserve = null;
				$error   = error_get_last();
				if ( ! $answered && $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
					while ( ob_get_level() > $level ) {
						ob_end_clean(); }
					if ( ! headers_sent() ) {
						status_header( 500 );
						header( 'Content-Type: application/json; charset=utf-8' );
					}
					echo wp_json_encode(
						array(
							'success' => false,
							'data'    => array( 'message' => __( 'PHP interrupted this batch (memory or execution limit). Saved progress is retained. Check the PHP error log, then resume.', 'simple-image-optimizer' ) ),
						)
					);
				}
			}
		);
		$lock = new Lock();
		try {
			if ( ! current_user_can( 'manage_options' ) ) {
				throw new \RuntimeException( __( 'Administrator access is required.', 'simple-image-optimizer' ), 403 ); }
			$method = isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
			if ( 'post' !== $method ) {
				throw new \RuntimeException( __( 'A POST request is required.', 'simple-image-optimizer' ), 405 ); }
			$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
			if ( ! wp_verify_nonce( $nonce, 'sio_request' ) ) {
				throw new \RuntimeException( __( 'Your session has expired. Reload this page; your progress is saved.', 'simple-image-optimizer' ), 403 );
			}
			$command = isset( $_POST['command'] ) && is_string( $_POST['command'] ) ? sanitize_key( $_POST['command'] ) : '';
			$jobs    = new JobManager();
			if ( 'status' === $command ) {
				$result = $jobs->snapshot();
			} else {
				$lock->acquire();
				if ( 'settings' === $command || 'start' === $command ) {
					// Sanitization is performed field by field by Settings::sanitize() after decoding.
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON must retain its syntax until decoded and validated below.
					$raw = isset( $_POST['settings'] ) && is_string( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : '';
					try {
						$input = json_decode( $raw, true, 16, JSON_THROW_ON_ERROR ); } catch ( \JsonException $e ) {
						throw new \RuntimeException( __( 'Invalid settings.', 'simple-image-optimizer' ), 400 ); }
						if ( ! is_array( $input ) ) {
							throw new \RuntimeException( __( 'Invalid settings.', 'simple-image-optimizer' ), 400 ); }
						$settings = Settings::sanitize( $input );
						if ( 'settings' === $command ) {
							update_option( 'sio_settings', $settings, false );
							$result = $jobs->snapshot();
						} else {
							$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : '';
							if ( 'optimize' === $mode ) {
								Environment::requireOptimization(); }
							$job = $jobs->create( $mode, $settings );
							update_option( 'sio_settings', $settings, false );
							$result = $jobs->snapshot( $job['id'] );
						}
				} elseif ( in_array( $command, array( 'tick', 'pause', 'resume', 'stop' ), true ) ) {
					$id      = isset( $_POST['job_id'] ) && is_scalar( $_POST['job_id'] ) ? absint( wp_unslash( $_POST['job_id'] ) ) : 0;
					$current = $jobs->current();
					if ( ! $current || $id !== $current['id'] ) {
						throw new \RuntimeException( __( 'The active job has changed. Refresh its status.', 'simple-image-optimizer' ), 409 ); }
					if ( 'optimize' === $current['mode'] && in_array( $command, array( 'tick', 'resume' ), true ) ) {
						Environment::requireOptimization(); }
					if ( 'tick' === $command ) {
						$result = ( new BatchProcessor() )->tick( $id ); } else {
						$jobs->control( $id, $command );
						$result = $jobs->snapshot( $id ); }
				} else {
					throw new \RuntimeException( __( 'Unknown command.', 'simple-image-optimizer' ), 400 ); }
				$lock->release();
			}
			$answered = true;
			while ( ob_get_level() > $level ) {
				ob_end_clean(); }
			wp_send_json_success( $result );
		} catch ( \Throwable $e ) {
			$lock->release();
			$answered = true;
			while ( ob_get_level() > $level ) {
				ob_end_clean(); }
			$code = in_array( $e->getCode(), array( 400, 403, 404, 405, 409 ), true ) ? $e->getCode() : 500;
			wp_send_json_error( array( 'message' => Logger::redact( $e->getMessage() ) ), $code );
		}
	}

	private function authorizeDownload( string $type ): int {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'simple-image-optimizer' ), '', array( 'response' => 403 ) ); }
		$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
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
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,created_at,level,path,message,saved FROM %i WHERE job_id=%d AND id>%d ORDER BY id LIMIT 200', Installer::table( 'logs' ), $id, $cursor ), ARRAY_A );
			foreach ( $rows as $row ) {
				echo wp_json_encode( $row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n";
				$cursor = (int) $row['id'];
			}
		} while ( count( $rows ) === 200 );
		exit;
	}

	public function downloadBackup(): void {
		global $wpdb;
		$id  = $this->authorizeDownload( 'backup' );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table( 'backups' ), $id ), ARRAY_A );
		if ( ! $row ) {
			wp_die( esc_html__( 'Backup not found.', 'simple-image-optimizer' ), '', array( 'response' => 404 ) ); }
		$store = new BackupStore();
		try {
			$store->read( $row, static function () {} ); } catch ( \Throwable $e ) {
			wp_die( esc_html( Logger::redact( $e->getMessage() ) ), '', array( 'response' => 500 ) ); }
			nocache_headers();
			header( 'Content-Type: application/octet-stream' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( wp_basename( $row['path'] ) ) . '"' );
			header( 'Content-Length: ' . (int) $row['bytes'] );
			header( 'X-Content-Type-Options: nosniff' );
			$store->read(
				$row,
				static function ( string $chunk ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated binary attachment bytes must not be HTML-escaped.
					echo $chunk;
				}
			);
		exit;
	}
}
