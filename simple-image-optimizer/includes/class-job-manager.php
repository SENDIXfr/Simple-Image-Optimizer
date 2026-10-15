<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.

defined( 'ABSPATH' ) || exit;

final class JobManager {
	public function current(): ?array {
		global $wpdb;
		$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 1', Installer::table( 'jobs' ) ), ARRAY_A );
		Installer::checkDatabase();
		return $job ? $this->decode( $job ) : null;
	}

	public function get( int $id ): array {
		global $wpdb;
		$job = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table( 'jobs' ), $id ), ARRAY_A );
		Installer::checkDatabase();
		if ( ! $job ) {
			throw new \RuntimeException( __( 'Job not found.', 'simple-image-optimizer' ), 404 ); }
		return $this->decode( $job );
	}

	private function decode( array $job ): array {
		$job['settings'] = json_decode( $job['settings'], true, 32, JSON_THROW_ON_ERROR );
		foreach ( array( 'id', 'cursor_id', 'max_id', 'scan_total', 'scanned' ) as $key ) {
			$job[ $key ] = (int) $job[ $key ]; }
		return $job;
	}

	/** Caller holds the global lock throughout mutations. */
	public function create( string $mode, array $settings ): array {
		global $wpdb;
		if ( ! in_array( $mode, array( 'analyze', 'simulate', 'optimize' ), true ) ) {
			throw new \RuntimeException( __( 'Unknown action.', 'simple-image-optimizer' ), 400 );
		}
		$current = $this->current();
		if ( $current && in_array( $current['status'], array( 'running', 'paused' ), true ) ) {
			throw new \RuntimeException( __( 'Resume or stop the existing job before starting another one.', 'simple-image-optimizer' ), 409 );
		}
		$max   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(ID),0) FROM %i WHERE post_type='attachment' AND post_mime_type LIKE %s", $wpdb->posts, 'image/%' ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type='attachment' AND post_mime_type LIKE %s AND ID<=%d", $wpdb->posts, 'image/%', $max ) );
		$row   = array(
			'mode'         => $mode,
			'status'       => 'running',
			'phase'        => 'library',
			'settings'     => wp_json_encode( $settings ),
			'max_id'       => $max,
			'scan_total'   => $count,
			'current_file' => '',
			'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
		);
		$created = $wpdb->insert( $wpdb->prefix . 'sio_jobs', $row );
		if ( false === $created ) {
			throw new \RuntimeException( __( 'Cannot create the queue. Check the database.', 'simple-image-optimizer' ) );
		}
		$id = (int) $wpdb->insert_id;
		$mode_labels = array( 'analyze' => __( 'Analysis', 'simple-image-optimizer' ), 'simulate' => __( 'Simulation', 'simple-image-optimizer' ), 'optimize' => __( 'Optimization', 'simple-image-optimizer' ) );
		$scope_label = 'orphans' === $settings['scope'] ? __( 'Unreferenced files', 'simple-image-optimizer' ) : __( 'Media library', 'simple-image-optimizer' );
		/* translators: 1: job mode, 2: selected scope. */
		Logger::write( $id, 'info', '', sprintf( __( 'Job created: %1$s; scope: %2$s. Settings are fixed for this run.', 'simple-image-optimizer' ), $mode_labels[ $mode ], $scope_label ) );
		return $this->get( $id );
	}

	public function update( int $id, array $values ): void {
		global $wpdb;
		$values['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $wpdb->update( $wpdb->prefix . 'sio_jobs', $values, array( 'id' => $id ) ) ) {
			throw new \RuntimeException( __( 'Cannot save job progress.', 'simple-image-optimizer' ) );
		}
	}

	public function control( int $id, string $action ): void {
		$job = $this->get( $id );
		if ( ! in_array( $job['status'], array( 'running', 'paused' ), true ) ) {
			throw new \RuntimeException( __( 'This job has finished or been stopped.', 'simple-image-optimizer' ), 409 );
		}
		$states = array(
			'pause'  => 'paused',
			'resume' => 'running',
			'stop'   => 'stopped',
		);
		if ( ! isset( $states[ $action ] ) ) {
			throw new \RuntimeException( __( 'Invalid command.', 'simple-image-optimizer' ), 400 ); }
		if ( 'stop' === $action ) {
			( new BatchProcessor() )->reconcileBeforeStop( $job ); }
		$this->update( $id, array( 'status' => $states[ $action ] ) );
		Logger::write(
			$id,
			'info',
			'',
			array(
				'pause'  => __( 'Job paused.', 'simple-image-optimizer' ),
				'resume' => __( 'Job resumed.', 'simple-image-optimizer' ),
				'stop'   => __( 'Job stopped. Files already processed are kept.', 'simple-image-optimizer' ),
			)[ $action ]
		);
	}

	public function snapshot( ?int $id = null ): array {
		global $wpdb;
		$job          = $id ? $this->get( $id ) : $this->current();
		$totals       = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(saved),0) AS saved, COALESCE(SUM(CASE WHEN saved>0 THEN 1 ELSE 0 END),0) AS changed, COALESCE(SUM(CASE WHEN level=\'error\' THEN 1 ELSE 0 END),0) AS errors FROM %i', Installer::table( 'logs' ) ), ARRAY_A );
		$backup_bytes = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(bytes),0) FROM %i', Installer::table( 'backups' ) ) );
		$backups      = $wpdb->get_results( $wpdb->prepare( 'SELECT id,path,bytes,created_at FROM %i ORDER BY id DESC LIMIT 10', Installer::table( 'backups' ) ), ARRAY_A ) ?: array();
		foreach ( $backups as &$backup ) {
			$backup['url'] = add_query_arg(
				array(
					'action'   => 'sio_backup',
					'id'       => (int) $backup['id'],
					'_wpnonce' => wp_create_nonce( 'sio_backup_' . (int) $backup['id'] ),
				),
				admin_url( 'admin-post.php' )
			);
		}
		unset( $backup );
		$out = array(
			'job'          => $job,
			'totals'       => $totals,
			'backup_bytes' => $backup_bytes,
			'backups'      => $backups,
			'settings'     => Settings::get(),
			'logs'         => array(),
			'stats'        => null,
		);
		if ( $job ) {
			$out['stats']        = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status IN (\'done\',\'error\') THEN 1 ELSE 0 END),0) AS processed,
                COALESCE(SUM(eligible),0) AS eligible, COALESCE(SUM(bytes_before),0) AS bytes,
                COALESCE(SUM(estimate),0) AS estimate, COALESCE(SUM(saved),0) AS saved,
                COALESCE(SUM(CASE WHEN outcome=\'optimized\' THEN 1 ELSE 0 END),0) AS changed,
                COALESCE(SUM(CASE WHEN status=\'error\' THEN 1 ELSE 0 END),0) AS errors
                FROM %i WHERE job_id=%d',
					Installer::table( 'items' ),
					$job['id']
				),
				ARRAY_A
			);
			$out['logs']         = Logger::recent( $job['id'] );
			$out['download_url'] = add_query_arg(
				array(
					'action'   => 'sio_log',
					'id'       => $job['id'],
					'_wpnonce' => wp_create_nonce( 'sio_log_' . $job['id'] ),
				),
				admin_url( 'admin-post.php' )
			);
		}
		return $out;
	}
}
