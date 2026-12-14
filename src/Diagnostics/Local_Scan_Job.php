<?php
/**
 * Background local scan. The admin request only queues it.
 *
 * @package CatalogDoctor
 * @since   0.2.1
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Local_Scan_Job
 *
 * @since 0.2.1
 */
final class Local_Scan_Job {

	const OPTION_KEY = 'catalog_doctor_local_scan_job';

	const HOOK = 'catalog_doctor_local_scan';

	const STALE_SECONDS = 900;

	/**
	 * Register the one-shot runner.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'run' ) );
	}

	/**
	 * Queue a scan unless one is already running.
	 *
	 * @since 0.2.1
	 * @return array<string, mixed>
	 */
	public function enqueue() {
		$this->recover_stale();
		$job = $this->get();

		if ( in_array( (string) $job['status'], array( 'queued', 'running' ), true ) ) {
			if ( 'queued' === (string) $job['status'] && ! $this->has_pending_action() ) {
				$this->schedule();
			}

			return array(
				'ok'     => true,
				'status' => (string) $job['status'],
				'job'    => $this->public_job(),
			);
		}

		$this->save(
			array(
				'status'      => 'queued',
				'message'     => '',
				'queued_at'   => gmdate( 'c' ),
				'started_at'  => '',
				'finished_at' => '',
			)
		);
		$this->schedule();

		return array(
			'ok'     => true,
			'status' => 'queued',
			'job'    => $this->public_job(),
		);
	}

	/**
	 * Status for the admin poll, plus the last finished scan when complete.
	 *
	 * @since 0.2.1
	 * @return array<string, mixed>
	 */
	public function status_payload() {
		$this->recover_stale();
		$job  = $this->public_job();
		$scan = null;

		if ( 'completed' === $job['status'] ) {
			$scan = ( new Local_Scan_Service() )->last();
		}

		return array(
			'ok'   => true,
			'job'  => $job,
			'scan' => $scan,
		);
	}

	/**
	 * Run the queued scan.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function run() {
		$job = $this->get();

		if ( 'queued' !== (string) $job['status'] ) {
			return;
		}

		$this->save(
			array(
				'status'     => 'running',
				'started_at' => gmdate( 'c' ),
			)
		);

		try {
			( new Local_Scan_Service() )->run();
			$this->save(
				array(
					'status'      => 'completed',
					'message'     => '',
					'finished_at' => gmdate( 'c' ),
				)
			);
		} catch ( \Throwable $throwable ) {
			$this->save(
				array(
					'status'      => 'failed',
					'message'     => sanitize_text_field( $throwable->getMessage() ),
					'finished_at' => gmdate( 'c' ),
				)
			);
		}
	}

	/**
	 * Clear a stuck queued/running job, or reschedule a queued job with no action.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function recover_stale() {
		$job    = $this->get();
		$status = (string) $job['status'];

		if ( ! in_array( $status, array( 'queued', 'running' ), true ) ) {
			return;
		}

		$stamp = 'running' === $status ? (string) $job['started_at'] : (string) $job['queued_at'];
		$at    = $stamp ? strtotime( $stamp ) : false;

		if ( $at && ( time() - $at ) > self::STALE_SECONDS ) {
			$this->save(
				array(
					'status'      => 'failed',
					'message'     => 'stale',
					'finished_at' => gmdate( 'c' ),
				)
			);
			return;
		}

		if ( 'queued' === $status && ! $this->has_pending_action() ) {
			$this->schedule();
		}
	}

	/**
	 * Reset the job option (deactivation).
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function reset() {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Stored job.
	 *
	 * @since 0.2.1
	 * @return array<string, string>
	 */
	public function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args(
			$stored,
			array(
				'status'      => '',
				'message'     => '',
				'queued_at'   => '',
				'started_at'  => '',
				'finished_at' => '',
			)
		);
	}

	/**
	 * Public job fields.
	 *
	 * @since 0.2.1
	 * @return array<string, string>
	 */
	public function public_job() {
		$job = $this->get();

		return array(
			'status'      => (string) $job['status'],
			'message'     => (string) $job['message'],
			'queued_at'   => (string) $job['queued_at'],
			'started_at'  => (string) $job['started_at'],
			'finished_at' => (string) $job['finished_at'],
		);
	}

	/**
	 * Merge and save.
	 *
	 * @since 0.2.1
	 * @param array<string, string> $values Values.
	 * @return void
	 */
	private function save( array $values ) {
		update_option( self::OPTION_KEY, array_merge( $this->get(), $values ), false );
	}

	/**
	 * Whether Action Scheduler or WP-Cron still has this hook pending.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	private function has_pending_action() {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, array(), 'catalog-doctor' ) ) {
			return true;
		}

		return function_exists( 'wp_next_scheduled' ) && false !== wp_next_scheduled( self::HOOK );
	}

	/**
	 * Queue on Action Scheduler, or one WP-Cron event.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	private function schedule() {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), 'catalog-doctor', true );
			return;
		}

		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time(), self::HOOK );
		}

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}
}
