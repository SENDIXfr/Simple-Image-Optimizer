<?php
namespace Sendix\ImageOptimizer;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom persistent job/backup tables require fresh state under the OS lock; no core storage API exists.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are data: HTTP boundaries JSON-encode them, HTML views escape them, and logs render via textContent.
// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink -- Only guarded internal temporary files are deleted; bypass deletion filters that could redirect cleanup outside uploads.

defined( 'ABSPATH' ) || exit;

final class BatchProcessor {
	public function reconcileBeforeStop( array $job ): void {
		global $wpdb;
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE job_id=%d AND status='working' AND receipt<>''", Installer::table( 'items' ), $job['id'] ), ARRAY_A );
		Installer::checkDatabase();
		foreach ( $items as $item ) {
			$receipt = json_decode( $item['receipt'], true, 32, JSON_THROW_ON_ERROR );
			$hash    = (string) hash_file( 'sha256', PathGuard::resolve( $item['path'] ) );
			if ( ! empty( $receipt['content_hash'] ) && hash_equals( $receipt['content_hash'], $hash ) ) {
				$this->finalizeReceipt( $job, $item, $receipt );
			} elseif ( hash_equals( $receipt['source_hash'], $hash ) ) {
				$this->cleanTemp( $receipt );
				$this->saveItem(
					(int) $item['id'],
					array(
						'status'  => 'pending',
						'receipt' => '',
					)
				);
			} else {
				/* translators: %s: relative path of the interrupted file. */
				throw new \RuntimeException( sprintf( __( 'Check the interrupted file before stopping: %s', 'simple-image-optimizer' ), $item['path'] ) );
			}
		}
	}

	public function tick( int $id ): array {
		global $wpdb;
		$jobs = new JobManager();
		$job  = $jobs->get( $id );
		if ( 'running' !== $job['status'] ) {
			return $jobs->snapshot( $id ); }
		$seconds  = (int) ini_get( 'max_execution_time' );
		$budget   = $seconds > 0 ? min( 12, max( 1, $seconds - 5 ) ) : 12;
		$deadline = microtime( true ) + $budget;
		if ( 'process' !== $job['phase'] ) {
			( new ImageScanner() )->step( $job, $deadline );
			return $jobs->snapshot( $id );
		}
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE job_id=%d AND status IN ('pending','working') ORDER BY id LIMIT %d", Installer::table( 'items' ), $id, $job['settings']['batch_size'] ), ARRAY_A );
		Installer::checkDatabase();
		foreach ( $items as $item ) {
			$jobs->update( $id, array( 'current_file' => $item['path'] ) );
			$this->item( $job, $item );
			if ( 'running' !== $jobs->get( $id )['status'] || microtime( true ) >= $deadline ) {
				break; }
		}
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE job_id=%d AND status IN ('pending','working')", Installer::table( 'items' ), $id ) );
		Installer::checkDatabase();
		if ( 0 === $left && 'running' === $jobs->get( $id )['status'] ) {
			$jobs->update(
				$id,
				array(
					'status'       => 'completed',
					'current_file' => '',
				)
			);
			Logger::write( $id, 'info', '', __( 'Job completed.', 'simple-image-optimizer' ), 0, 'complete:' . $id );
		}
		return $jobs->snapshot( $id );
	}

	private function item( array $job, array $item ): void {
		global $wpdb;
		$processor = new ImageProcessor();
		$receipt   = '' !== $item['receipt'] ? json_decode( $item['receipt'], true, 32, JSON_THROW_ON_ERROR ) : null;
		$committed = false;
		try {
			if ( 'orphans' === $job['settings']['scope'] && ( new ImageScanner() )->referenced( $job['id'], $item['path'] ) ) {
				$this->finish( $job, $item, 'referenced', 0, __( 'This file is now referenced: skipped.', 'simple-image-optimizer' ) );
				return;
			}
			if ( $receipt ) {
				$path   = PathGuard::resolve( $item['path'] );
				$digest = (string) hash_file( 'sha256', $path );
				if ( ! empty( $receipt['content_hash'] ) && hash_equals( $receipt['content_hash'], $digest ) ) {
					$committed = true;
					$this->finalizeReceipt( $job, $item, $receipt );
					return;
				}
				if ( ! hash_equals( $receipt['source_hash'], $digest ) ) {
					throw new \RuntimeException( __( 'The source differs from the interruption receipt; manual verification is required.', 'simple-image-optimizer' ) );
				}
				$this->cleanTemp( $receipt );
				$receipt = null;
			}
			$info = $processor->inspect( $item['path'], $job['settings'] );
			$this->saveItem(
				(int) $item['id'],
				array(
					'status'       => 'working',
					'eligible'     => (int) $info['eligible'],
					'bytes_before' => $info['bytes'],
					'estimate'     => $info['estimate'],
					'receipt'      => '',
				)
			);
			if ( 'optimize' !== $job['mode'] ) {
				$this->finish(
					$job,
					$item,
					$info['eligible'] ? 'candidate' : 'unchanged',
					0,
					/* translators: 1: source width, 2: source height, 3: target width, 4: target height in pixels. */
					$info['eligible'] ? sprintf( __( 'Simulation: %1$d × %2$d → %3$d × %4$d px; no file changed.', 'simple-image-optimizer' ), $info['width'], $info['height'], $info['target_width'], $info['target_height'] ) : __( 'Dimensions are within the limits: image kept.', 'simple-image-optimizer' )
				);
				return;
			}
			$result = $processor->process(
				$item['path'],
				$job['settings'],
				function ( array $prepared ) use ( $item, &$receipt ) {
					$this->saveItem( (int) $item['id'], array( 'receipt' => wp_json_encode( $prepared ) ) );
					$receipt = $prepared;
				}
			);
			if ( 'optimized' === $result['outcome'] ) {
				$committed = true;
				$this->finalizeReceipt( $job, $item, $result['receipt'] );
			} else {
				$messages = array(
					'unchanged'    => __( 'Dimensions are within the limits: image kept.', 'simple-image-optimizer' ),
					'no_gain'      => __( 'The result is larger or the same size: original kept.', 'simple-image-optimizer' ),
					'already_done' => __( 'Already checked with these settings: file kept.', 'simple-image-optimizer' ),
				);
				$this->finish( $job, $item, $result['outcome'], 0, $messages[ $result['outcome'] ] );
			}
		} catch ( \Throwable $e ) {
			// A fatal/timeout between rename and metadata is reconciled from the prepared receipt next time.
			if ( $receipt && ! empty( $receipt['content_hash'] ) && ! $committed ) {
				try {
					$committed = hash_equals( $receipt['content_hash'], (string) hash_file( 'sha256', PathGuard::resolve( $item['path'] ) ) ); } catch ( \Throwable $ignored ) {
					/* Preserve receipt if disk state cannot be confirmed. */ $committed = true; }
			}
			if ( $committed ) {
				( new JobManager() )->update( $job['id'], array( 'status' => 'paused' ) );
				/* translators: %s: underlying metadata error. */
				Logger::write( $job['id'], 'error', $item['path'], sprintf( __( 'Resume is required to confirm metadata: %s', 'simple-image-optimizer' ), $e->getMessage() ) );
			} else {
				$animated = $e instanceof ImageException && in_array( $e->reason, array( 'animated', 'multipage' ), true );
				$this->saveItem(
					(int) $item['id'],
					array(
						'status'  => $animated ? 'done' : 'error',
						'outcome' => $animated ? 'animated' : 'error',
						'receipt' => '',
					)
				);
				Logger::write( $job['id'], $animated ? 'warning' : 'error', $item['path'], $e->getMessage(), 0, 'item:' . $item['id'] );
			}
		}
	}

	private function finalizeReceipt( array $job, array $item, array $receipt ): void {
		( new MetadataUpdater() )->sync( $job['id'], $item['path'], $receipt );
		( new ImageProcessor() )->remember( $item['path'], $receipt['content_hash'], $job['settings'], 'optimized' );
		$this->cleanTemp( $receipt );
		$this->saveItem(
			(int) $item['id'],
			array(
				'bytes_before' => $receipt['bytes_before'],
				'eligible'     => 1,
			)
		);
		$this->finish(
			$job,
			$item,
			'optimized',
			(int) $receipt['saved'],
			sprintf(
				/* translators: 1: output width, 2: output height, 3: saved space, 4: optional backup description. */
				__( 'Optimized: %1$d × %2$d px, %3$s saved.%4$s', 'simple-image-optimizer' ),
				$receipt['width'],
				$receipt['height'],
				size_format( $receipt['saved'] ),
				/* translators: %d: backup record ID. Leading space separates this from the previous sentence. */
				$receipt['backup_id'] ? sprintf( __( ' Backup #%d.', 'simple-image-optimizer' ), $receipt['backup_id'] ) : ''
			)
		);
	}

	private function cleanTemp( array $receipt ): void {
		if ( empty( $receipt['temp'] ) || ! preg_match( '~(^|/)\.sio-tmp-[a-f0-9]{32}\.(jpe?g|jpe|png|webp)$~i', $receipt['temp'] ) ) {
			return; }
		try {
			$temp = PathGuard::resolve( $receipt['temp'], true ); } catch ( \Throwable $e ) {
			return; }
			if ( is_file( $temp ) ) {
				@unlink( $temp ); }
	}

	private function finish( array $job, array $item, string $outcome, int $saved, string $message ): void {
		// Unique log event + per-item totals make a retried request idempotent.
		Logger::write( $job['id'], 'info', $item['path'], $message, $saved, 'item:' . $item['id'] );
		$this->saveItem(
			(int) $item['id'],
			array(
				'status'  => 'done',
				'outcome' => $outcome,
				'saved'   => $saved,
				'receipt' => '',
			)
		);
	}

	private function saveItem( int $id, array $values ): void {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->prefix . 'sio_items', $values, array( 'id' => $id ) ) ) {
			throw new \RuntimeException( __( 'Cannot save the current file state.', 'simple-image-optimizer' ) );
		}
	}
}
