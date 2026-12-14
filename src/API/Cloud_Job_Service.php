<?php
/**
 * SaaS-initiated catalog refresh. The plugin does not poll SaaS for work.
 *
 * Wake: SaaS POST /cloud/jobs/collect (HMAC) → 202 → one-shot local runner
 * pushes POST /products/sync and POST /cloud/jobs/{id}/data-ready.
 * Results arrive on POST /cloud/jobs/{id}/results. Manual wp-admin sync
 * creates the job itself and pushes inline, so it still works when the
 * store cannot accept a wake.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\API;

use CatalogDoctor\Auth\Auth_Interface;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\Support\Cloud_Feedback;
use CatalogDoctor\Support\Cloud_Logger;
use CatalogDoctor\Support\Site_Identity;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cloud_Job_Service
 *
 * @since 0.2.0
 */
final class Cloud_Job_Service {

	const HOOK = 'catalog_doctor_cloud_job_collect';

	/**
	 * Auth.
	 *
	 * @var Auth_Interface
	 */
	private $auth;

	/**
	 * Client.
	 *
	 * @var Client_Interface
	 */
	private $client;

	/**
	 * Job option.
	 *
	 * @var Cloud_Job_Store
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 * @param Auth_Interface       $auth   Auth.
	 * @param Client_Interface     $client Client.
	 * @param Cloud_Job_Store|null $jobs   Store.
	 */
	public function __construct( Auth_Interface $auth, Client_Interface $client, $jobs = null ) {
		$this->auth   = $auth;
		$this->client = $client;
		$this->jobs   = $jobs instanceof Cloud_Job_Store ? $jobs : new Cloud_Job_Store();
	}

	/**
	 * One-shot collect runner. Not a SaaS work poller.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'run_collect' ), 10, 1 );
	}

	/**
	 * Accept a signed wake. Same job id is idempotent. A different in-flight job is 409.
	 *
	 * @since 0.2.0
	 * @param array<string, mixed> $body Collect body.
	 * @return array<string, mixed>
	 */
	public function accept_wake( array $body ) {
		$this->recover_stale();
		$parsed = $this->parse_collect_body( $body );
		if ( empty( $parsed['ok'] ) ) {
			return $parsed;
		}

		$job_id = $parsed['job_id'];
		$key    = $parsed['idempotency_key'];
		$stored = $this->jobs->get();
		$same   = (string) $stored['job_id'] === $job_id && ( '' === $key || (string) $stored['idempotency_key'] === $key );

		if ( $same && '' !== (string) $stored['job_id'] ) {
			$status = (string) $stored['status'];

			// Still collecting/processing inside the deadline: acknowledge, do not reschedule.
			if ( in_array( $status, array( 'collecting', 'processing', 'delivering' ), true ) && $this->jobs->is_in_flight() ) {
				Cloud_Logger::info(
					'collect duplicate wake',
					array(
						'job_id'  => $job_id,
						'trigger' => (string) $stored['trigger'],
						'status'  => $status,
					)
				);
				return $this->accepted( $job_id );
			}

			if ( 'accepted' === $status ) {
				$this->schedule( $job_id );
				return $this->accepted( $job_id );
			}

			// Expired/failed with mid-push progress: start() resets to accepted (update cannot).
			// clear_progress_unless_job keeps the same job_id cursor so the next chunk continues.
			if ( in_array( $status, array( 'expired', 'failed' ), true ) && Sync_Service::has_progress_for( $job_id ) ) {
				$this->jobs->start(
					$job_id,
					array(
						'idempotency_key' => $key,
						'trigger'         => $parsed['trigger'],
						'type'            => 'cd_catalog_refresh',
					)
				);
				$this->schedule( $job_id );
				Cloud_Logger::info(
					'collect resume wake',
					array(
						'job_id'  => $job_id,
						'trigger' => $parsed['trigger'],
						'status'  => $status,
					)
				);
				return $this->accepted( $job_id );
			}

			if ( ! in_array( $status, array( 'expired', 'failed' ), true ) ) {
				return $this->accepted( $job_id );
			}
			// expired/failed without progress: fall through to start() for a fresh push.
		}

		if ( $this->jobs->is_in_flight() ) {
			return array(
				'ok'          => false,
				'error'       => 'job_in_progress',
				'message'     => __( 'A cloud scan is already in progress for this store.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				'job_id'      => (string) $stored['job_id'],
				'status_code' => 409,
			);
		}

		$this->jobs->start(
			$job_id,
			array(
				'idempotency_key' => $key,
				'trigger'         => $parsed['trigger'],
				'type'            => 'cd_catalog_refresh',
			)
		);
		$this->schedule( $job_id );
		Cloud_Logger::info(
			'collect accepted',
			array(
				'job_id'  => $job_id,
				'trigger' => $parsed['trigger'],
				'status'  => 'accepted',
			)
		);

		return $this->accepted( $job_id );
	}

	/**
	 * Push the catalog for an accepted job. Invoked by the one-shot runner.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return void
	 */
	public function run_collect( $job_id ) {
		$job_id = (string) $job_id;
		$stored = $this->jobs->get();

		if ( (string) $stored['job_id'] !== $job_id || 'accepted' !== (string) $stored['status'] ) {
			return;
		}

		if ( ! $this->acquire_lock( $job_id ) ) {
			return;
		}

		$this->jobs->update(
			array(
				'status' => 'collecting',
			)
		);

		try {
			$this->push_catalog( $job_id );
		} finally {
			$this->release_lock( $job_id );
		}
	}

	/**
	 * Merchant clicked Sync in wp-admin. Creates the job, then pushes inline.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public function start_manual() {
		$this->recover_stale();

		if ( ! Consent::allows_outbound() ) {
			return Consent::denied_response();
		}

		if ( ! $this->auth->is_connected() ) {
			return array(
				'ok'      => false,
				'error'   => 'not_connected',
				'message' => __( 'Connect Catalog Doctor before syncing catalog data.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		if ( $this->jobs->is_in_flight() ) {
			$stored = $this->jobs->get();
			return array(
				'ok'      => false,
				'error'   => 'job_in_progress',
				'message' => __( 'A cloud scan is already in progress for this store.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				'job_id'  => (string) $stored['job_id'],
			);
		}

		$token   = $this->auth->get_store_token();
		$unique  = bin2hex( random_bytes( 16 ) );
		$key     = 'manual:' . Site_Identity::uuid() . ':' . $unique;
		$created = $this->client->create_cloud_job(
			$token,
			array(
				'product_id'      => Cloud_Feedback::PRODUCT_ID,
				'site_uuid'       => Site_Identity::uuid(),
				'type'            => 'cd_catalog_refresh',
				'trigger'         => 'manual_plugin',
				'idempotency_key' => $key,
			)
		);

		$http = isset( $created['http_status'] ) ? (int) $created['http_status'] : 0;
		if ( in_array( $http, array( 404, 405 ), true ) ) {
			$legacy             = ( new Sync_Service( $this->auth, $this->client ) )->sync( false, '' );
			$legacy['protocol'] = 'legacy';
			Cloud_Logger::info( 'manual sync legacy fallback', array( 'http_status' => $http ) );
			return $legacy;
		}

		if ( empty( $created['ok'] ) || empty( $created['job_id'] ) ) {
			if ( empty( $created['message'] ) ) {
				$created['message'] = __( 'Catalog Doctor could not start a cloud sync.', 'nexbrin-catalog-doctor-for-woocommerce' );
			}
			return $created;
		}

		$job_id = sanitize_text_field( (string) $created['job_id'] );
		$this->jobs->start(
			$job_id,
			array(
				'idempotency_key' => $key,
				'trigger'         => 'manual_plugin',
				'type'            => 'cd_catalog_refresh',
			)
		);
		$this->schedule( $job_id );

		Cloud_Logger::info(
			'manual sync started',
			array(
				'job_id'  => $job_id,
				'trigger' => 'manual_plugin',
				'status'  => 'accepted',
			)
		);

		return $this->accepted( $job_id );
	}

	/**
	 * Persist a results push. Never writes WooCommerce products.
	 *
	 * @since 0.2.0
	 * @param string               $job_id Job id from the URL.
	 * @param array<string, mixed> $body   Results body.
	 * @return array<string, mixed>
	 */
	public function receive_results( $job_id, array $body ) {
		$job_id    = strtolower( (string) $job_id );
		$stored_id = strtolower( (string) $this->jobs->get()['job_id'] );

		if ( '' === $stored_id || $stored_id !== $job_id ) {
			return array(
				'ok'          => false,
				'error'       => 'job_mismatch',
				'message'     => __( 'Cloud results do not match the scan this store is running.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				'status_code' => 409,
			);
		}

		$parsed = $this->parse_results_body( $job_id, $body );
		if ( empty( $parsed['ok'] ) ) {
			return $parsed;
		}

		$status = $parsed['status'];
		if ( 'completed' === $status ) {
			$raw_count = isset( $body['issues'] ) && is_array( $body['issues'] ) ? count( $body['issues'] ) : 0;
			$this->jobs->save_display( $job_id, $body, 'push' );
			if ( $raw_count > Cloud_Job_Store::ISSUE_CAP ) {
				Cloud_Logger::info(
					'results truncated',
					array(
						'job_id'      => $job_id,
						'issue_count' => $raw_count,
					)
				);
			}
		} else {
			$this->jobs->mark_status(
				$job_id,
				$status,
				isset( $body['error'] ) ? (string) $body['error'] : '',
				isset( $body['message'] ) ? (string) $body['message'] : ''
			);
		}

		Cloud_Logger::info(
			'results stored',
			array(
				'job_id'  => $job_id,
				'status'  => $status,
				'scan_id' => isset( $body['scan_id'] ) ? sanitize_text_field( (string) $body['scan_id'] ) : '',
			)
		);

		if ( Consent::allows_outbound() && $this->auth->is_connected() ) {
			$ack = $this->client->acknowledge_cloud_job(
				$this->auth->get_store_token(),
				$job_id,
				array(
					'status'    => 'received',
					'site_uuid' => Site_Identity::uuid(),
				)
			);
			if ( empty( $ack['ok'] ) ) {
				Cloud_Logger::error(
					'ack failed',
					array(
						'job_id'      => $job_id,
						'http_status' => isset( $ack['http_status'] ) ? (int) $ack['http_status'] : 0,
						'error'       => isset( $ack['error'] ) ? (string) $ack['error'] : '',
					)
				);
			}
		}

		return array(
			'ok'          => true,
			'job_id'      => $job_id,
			'received'    => true,
			'status_code' => 200,
		);
	}

	/**
	 * Mark a collect that passed the deadline as expired so another scan can start.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function recover_stale() {
		$job    = $this->jobs->get();
		$status = (string) $job['status'];

		if ( ! in_array( $status, array( 'accepted', 'collecting', 'processing', 'delivering' ), true ) ) {
			return;
		}

		if ( $this->jobs->is_in_flight() ) {
			return;
		}

		$this->jobs->mark_status(
			(string) $job['job_id'],
			'expired',
			'expired',
			__( 'The cloud scan timed out before Catalog Doctor finished. Sync the catalog again. Local scans are unaffected.', 'nexbrin-catalog-doctor-for-woocommerce' )
		);
	}

	/**
	 * Admin-safe job summary.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public function public_job() {
		return array(
			'ok'  => true,
			'job' => $this->jobs->public_summary(),
		);
	}

	/**
	 * Job store.
	 *
	 * @since 0.2.0
	 * @return Cloud_Job_Store
	 */
	public function store() {
		return $this->jobs;
	}

	/**
	 * Sync catalog and signal data-ready.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return array<string, mixed>
	 */
	private function push_catalog( $job_id ) {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return $this->report_failure(
				$job_id,
				'consent_required',
				__( 'Catalog Doctor Cloud requires explicit consent before sending store or catalog data.', 'nexbrin-catalog-doctor-for-woocommerce' )
			);
		}

		$sync = ( new Sync_Service( $this->auth, $this->client ) )->sync( true, $job_id );
		if ( empty( $sync['ok'] ) ) {
			$message = isset( $sync['message'] ) ? (string) $sync['message'] : __( 'Catalog sync failed.', 'nexbrin-catalog-doctor-for-woocommerce' );
			$error   = isset( $sync['error'] ) ? (string) $sync['error'] : 'sync_failed';
			Cloud_Logger::error(
				'catalog sync failed',
				array(
					'job_id'      => $job_id,
					'error'       => $error,
					'http_status' => isset( $sync['http_status'] ) ? (int) $sync['http_status'] : 0,
				)
			);
			return $this->report_failure( $job_id, $error, $message );
		}

		$count = isset( $sync['products_count'] ) ? (int) $sync['products_count'] : 0;
		$this->jobs->update(
			array(
				'products_count' => $count,
				'status'         => 'collecting',
			)
		);

		$ready = $this->client->signal_cloud_job_data_ready(
			$this->auth->get_store_token(),
			$job_id,
			array(
				'products_count' => $count,
				'site_uuid'      => Site_Identity::uuid(),
				'product_id'     => Cloud_Feedback::PRODUCT_ID,
			)
		);

		return $this->finish_ready( $job_id, $count, is_array( $ready ) ? $ready : array() );
	}

	/**
	 * Apply the data-ready response. Mock mode simulates the later results push.
	 *
	 * @since 0.2.0
	 * @param string               $job_id Job id.
	 * @param int                  $count  Products sent.
	 * @param array<string, mixed> $ready  Data-ready response.
	 * @return array<string, mixed>
	 */
	private function finish_ready( $job_id, $count, array $ready ) {
		$stored = $this->jobs->get();
		if ( (string) $stored['job_id'] !== (string) $job_id ) {
			return array(
				'ok'       => false,
				'error'    => 'job_mismatch',
				'message'  => __( 'Cloud results do not match the scan this store is running.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				'protocol' => 'cloud_job',
				'job_id'   => (string) $job_id,
				'status'   => (string) $stored['status'],
			);
		}

		if ( ! Cloud_Job_Store::can_advance( (string) $stored['status'], 'processing' ) && 'processing' !== (string) $stored['status'] ) {
			return array(
				'ok'             => in_array( (string) $stored['status'], array( 'completed', 'processing', 'delivering' ), true ),
				'protocol'       => 'cloud_job',
				'job_id'         => (string) $job_id,
				'status'         => (string) $stored['status'],
				'products_count' => $count,
				'error'          => (string) $stored['error'],
				'message'        => (string) $stored['message'],
			);
		}

		$outcome = $this->ready_outcome( $ready );
		Cloud_Logger::info(
			'data-ready',
			array(
				'job_id'         => $job_id,
				'status'         => $outcome,
				'products_count' => $count,
				'http_status'    => isset( $ready['http_status'] ) ? (int) $ready['http_status'] : 0,
				'error'          => isset( $ready['error'] ) ? (string) $ready['error'] : '',
			)
		);

		if ( 'quota_blocked' === $outcome ) {
			$message = isset( $ready['message'] ) ? (string) $ready['message'] : __( 'Cloud scan limit reached. Local scans are unaffected.', 'nexbrin-catalog-doctor-for-woocommerce' );
			$this->jobs->mark_status( $job_id, 'quota_blocked', 'quota_exceeded', $message );
			return array(
				'ok'             => false,
				'error'          => 'quota_exceeded',
				'message'        => $message,
				'protocol'       => 'cloud_job',
				'job_id'         => $job_id,
				'status'         => 'quota_blocked',
				'products_count' => $count,
			);
		}

		if ( 'failed' === $outcome ) {
			$message = isset( $ready['message'] ) ? (string) $ready['message'] : __( 'Catalog Doctor could not start the cloud scan.', 'nexbrin-catalog-doctor-for-woocommerce' );
			$error   = isset( $ready['error'] ) ? (string) $ready['error'] : 'data_ready_failed';
			return $this->report_failure( $job_id, $error, $message );
		}

		$this->jobs->update(
			array(
				'status'         => 'processing',
				'products_count' => $count,
				'error'          => '',
				'message'        => '',
			)
		);

		if ( $this->client instanceof Mock_Client ) {
			$this->simulate_mock_delivery( $job_id );
		}

		$stored = $this->jobs->get();

		return array(
			'ok'             => 'failed' !== (string) $stored['status'] && 'quota_blocked' !== (string) $stored['status'],
			'protocol'       => 'cloud_job',
			'job_id'         => $job_id,
			'status'         => (string) $stored['status'],
			'products_count' => $count,
			'error'          => (string) $stored['error'],
			'message'        => (string) $stored['message'],
		);
	}

	/**
	 * Map a data-ready body to a local outcome.
	 *
	 * @since 0.2.0
	 * @param array<string, mixed> $ready Response.
	 * @return string processing, quota_blocked, or failed.
	 */
	private function ready_outcome( array $ready ) {
		$status = isset( $ready['status'] ) ? (string) $ready['status'] : '';
		$error  = isset( $ready['error'] ) ? (string) $ready['error'] : '';

		if ( 'quota_blocked' === $status || 'quota_exceeded' === $error ) {
			return 'quota_blocked';
		}

		if ( empty( $ready['ok'] ) ) {
			return 'failed';
		}

		return 'processing';
	}

	/**
	 * Debug mock has no inbound wake, so store GET /issues as the result.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return void
	 */
	private function simulate_mock_delivery( $job_id ) {
		$issues = $this->client->get_issues( $this->auth->get_store_token() );
		if ( ! is_array( $issues ) ) {
			return;
		}

		if ( isset( $issues['error'] ) && 'quota_exceeded' === $issues['error'] ) {
			$message = isset( $issues['message'] ) ? (string) $issues['message'] : '';
			$this->jobs->mark_status( $job_id, 'quota_blocked', 'quota_exceeded', $message );
			return;
		}

		if ( empty( $issues['ok'] ) ) {
			$message = isset( $issues['message'] ) ? (string) $issues['message'] : '';
			$error   = isset( $issues['error'] ) ? (string) $issues['error'] : 'scan_failed';
			$this->jobs->mark_status( $job_id, 'failed', $error, $message );
			return;
		}

		if ( empty( $issues['scan_id'] ) && ! empty( $issues['id'] ) ) {
			$issues['scan_id'] = $issues['id'];
		}
		$issues['apply_mode'] = 'manual';
		$this->jobs->save_display( $job_id, $issues, 'mock' );
	}

	/**
	 * Tell SaaS the collect failed, and record it locally without clearing issues.
	 *
	 * @since 0.2.0
	 * @param string $job_id  Job id.
	 * @param string $error   Machine code.
	 * @param string $message Human text.
	 * @return array<string, mixed>
	 */
	private function report_failure( $job_id, $error, $message ) {
		$error   = sanitize_key( (string) $error );
		$message = sanitize_text_field( (string) $message );
		if ( '' === $error ) {
			$error = 'sync_failed';
		}

		if ( Consent::allows_outbound() && $this->auth->is_connected() ) {
			$fail = $this->client->fail_cloud_job(
				$this->auth->get_store_token(),
				$job_id,
				array(
					'error'   => $error,
					'message' => $message,
				)
			);
			Cloud_Logger::error(
				'job failed',
				array(
					'job_id'      => $job_id,
					'error'       => $error,
					'http_status' => is_array( $fail ) && isset( $fail['http_status'] ) ? (int) $fail['http_status'] : 0,
				)
			);
		}

		$this->jobs->mark_status( $job_id, 'failed', $error, $message );

		return array(
			'ok'       => false,
			'error'    => $error,
			'message'  => $message,
			'protocol' => 'cloud_job',
			'job_id'   => $job_id,
			'status'   => 'failed',
		);
	}

	/**
	 * Validate a collect body.
	 *
	 * @since 0.2.0
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>
	 */
	private function parse_collect_body( array $body ) {
		$job_id = isset( $body['job_id'] ) ? strtolower( sanitize_text_field( (string) $body['job_id'] ) ) : '';
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $job_id ) ) {
			return $this->invalid_body( __( 'Cloud job id is missing or invalid.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( ! $this->site_matches( isset( $body['site_uuid'] ) ? $body['site_uuid'] : '' ) ) {
			return $this->invalid_body( __( 'Cloud job site id does not match this store.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$product = isset( $body['product_id'] ) ? (string) $body['product_id'] : '';
		if ( Cloud_Feedback::PRODUCT_ID !== $product ) {
			return $this->invalid_body( __( 'Cloud job product id does not match Catalog Doctor.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$type = isset( $body['type'] ) ? (string) $body['type'] : '';
		if ( 'cd_catalog_refresh' !== $type ) {
			return $this->invalid_body( __( 'Cloud job type is not a catalog refresh.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$trigger = isset( $body['trigger'] ) ? sanitize_key( (string) $body['trigger'] ) : '';
		if ( ! in_array( $trigger, array( 'scheduled', 'manual_portal', 'manual_plugin' ), true ) ) {
			return $this->invalid_body( __( 'Cloud job trigger is missing or invalid.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( isset( $body['collect'] ) && is_array( $body['collect'] ) && isset( $body['collect']['mode'] ) ) {
			if ( 'full_catalog' !== (string) $body['collect']['mode'] ) {
				return $this->invalid_body( __( 'Catalog Doctor only accepts a full catalog collect.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
			}
		}

		$key = isset( $body['idempotency_key'] ) ? sanitize_text_field( (string) $body['idempotency_key'] ) : '';
		if ( strlen( $key ) > 200 ) {
			$key = substr( $key, 0, 200 );
		}

		return array(
			'ok'              => true,
			'job_id'          => $job_id,
			'idempotency_key' => $key,
			'trigger'         => $trigger,
		);
	}

	/**
	 * Validate a results body.
	 *
	 * @since 0.2.0
	 * @param string               $job_id URL job id.
	 * @param array<string, mixed> $body   Body.
	 * @return array<string, mixed>
	 */
	private function parse_results_body( $job_id, array $body ) {
		$body_job = isset( $body['job_id'] ) ? strtolower( sanitize_text_field( (string) $body['job_id'] ) ) : '';
		if ( strtolower( (string) $job_id ) !== $body_job ) {
			return $this->invalid_body( __( 'Cloud job id does not match the request.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( ! $this->site_matches( isset( $body['site_uuid'] ) ? $body['site_uuid'] : '' ) ) {
			return $this->invalid_body( __( 'Cloud job site id does not match this store.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$status = isset( $body['status'] ) ? sanitize_key( (string) $body['status'] ) : '';
		if ( ! in_array( $status, array( 'completed', 'failed', 'quota_blocked' ), true ) ) {
			return $this->invalid_body( __( 'Cloud job result status is missing or invalid.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( 'completed' === $status && isset( $body['issues'] ) && ! is_array( $body['issues'] ) ) {
			return $this->invalid_body( __( 'Cloud job issues are missing.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		return array(
			'ok'     => true,
			'status' => $status,
		);
	}

	/**
	 * Compare a site UUID without treating it as a secret beyond constant-time equality.
	 *
	 * @since 0.2.0
	 * @param mixed $incoming Incoming value.
	 * @return bool
	 */
	private function site_matches( $incoming ) {
		$local    = strtolower( Site_Identity::uuid() );
		$incoming = strtolower( (string) $incoming );

		return hash_equals( $local, $incoming );
	}

	/**
	 * 422 envelope.
	 *
	 * @since 0.2.0
	 * @param string $message Message.
	 * @return array<string, mixed>
	 */
	private function invalid_body( $message ) {
		return array(
			'ok'          => false,
			'error'       => 'invalid_body',
			'message'     => $message,
			'status_code' => 422,
		);
	}

	/**
	 * 202 envelope.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return array<string, mixed>
	 */
	private function accepted( $job_id ) {
		return array(
			'ok'          => true,
			'job_id'      => $job_id,
			'status'      => 'accepted',
			'status_code' => 202,
		);
	}

	/**
	 * Queue the collect on Action Scheduler when WooCommerce provides it.
	 * Otherwise a single WP-Cron event. This does not ask SaaS for work.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return void
	 */
	private function schedule( $job_id ) {
		$args = array( (string) $job_id );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, $args, 'catalog-doctor', true );
			return;
		}

		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) ) {
			if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
				wp_schedule_single_event( time(), self::HOOK, $args );
			}
		}

		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Prevent two runners from pushing the same job.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return bool
	 */
	private function acquire_lock( $job_id ) {
		$key      = $this->lock_key( $job_id );
		$existing = get_option( $key, false );

		if ( is_numeric( $existing ) && ( time() - (int) $existing ) < 30 * MINUTE_IN_SECONDS ) {
			return false;
		}

		if ( false !== $existing ) {
			delete_option( $key );
		}

		return add_option( $key, time(), '', false );
	}

	/**
	 * Release the collect lock.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return void
	 */
	private function release_lock( $job_id ) {
		delete_option( $this->lock_key( $job_id ) );
	}

	/**
	 * Option key for a job lock.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return string
	 */
	private function lock_key( $job_id ) {
		return 'catalog_doctor_job_lock_' . md5( (string) $job_id );
	}
}
