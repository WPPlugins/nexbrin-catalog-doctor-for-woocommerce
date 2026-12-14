<?php
/**
 * Catalog Doctor SaaS HTTP contract.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\API;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Client_Interface
 */
interface Client_Interface {

	/**
	 * Create a one-time pairing session.
	 *
	 * @param array<string, mixed> $payload Store metadata.
	 * @return array<string, mixed>
	 */
	public function create_pairing_session( array $payload );

	/**
	 * Poll pairing session status.
	 *
	 * @param string $pairing_id Pairing id.
	 * @return array<string, mixed>
	 */
	public function get_pairing_status( $pairing_id );

	/**
	 * Optional explicit connect after pairing (if the API requires it).
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return array<string, mixed>
	 */
	public function connect_store( array $payload );

	/**
	 * Revoke the store credential remotely.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function disconnect_store( $token );

	/**
	 * Sync normalized products.
	 *
	 * @param string               $token    Store token.
	 * @param array<string, mixed> $payload  Products payload.
	 * @return array<string, mixed>
	 */
	public function sync_products( $token, array $payload );

	/**
	 * Request a cloud scan.
	 *
	 * @param string               $token   Store token.
	 * @param array<string, mixed> $payload Payload.
	 * @return array<string, mixed>
	 */
	public function create_scan( $token, array $payload );

	/**
	 * Get a cloud scan.
	 *
	 * @param string $token   Store token.
	 * @param string $scan_id Scan id.
	 * @return array<string, mixed>
	 */
	public function get_scan( $token, $scan_id );

	/**
	 * Get cloud issues.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_issues( $token );

	/**
	 * Submit opt-in feedback on a stored Cloud scan / AI job.
	 *
	 * Does not resend the AI narrative. Cloud already stored that against the job id.
	 *
	 * @param string               $token   Store token.
	 * @param string               $scan_id Scan / job id.
	 * @param array<string, mixed> $payload Allow-listed feedback payload.
	 * @return array<string, mixed>
	 */
	public function submit_scan_feedback( $token, $scan_id, array $payload );

	/**
	 * Get entitlements. SaaS is the source of truth.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_entitlements( $token );

	/**
	 * Get account display data.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_account( $token );

	/**
	 * Get usage counters.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_usage( $token );

	/**
	 * Create a manual plugin cloud job.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param array<string, mixed> $payload Job payload.
	 * @return array<string, mixed>
	 */
	public function create_cloud_job( $token, array $payload );

	/**
	 * Tell SaaS the catalog push finished and the scan may start.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Counts and identity.
	 * @return array<string, mixed>
	 */
	public function signal_cloud_job_data_ready( $token, $job_id, array $payload );

	/**
	 * Confirm a results push was stored.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Ack payload.
	 * @return array<string, mixed>
	 */
	public function acknowledge_cloud_job( $token, $job_id, array $payload );

	/**
	 * Report a collect failure after the wake was accepted.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Error payload.
	 * @return array<string, mixed>
	 */
	public function fail_cloud_job( $token, $job_id, array $payload );

	/**
	 * Read one cloud job. Optional; the admin UI uses the local job option.
	 *
	 * @since 0.2.0
	 * @param string $token  Store token.
	 * @param string $job_id Job id.
	 * @return array<string, mixed>
	 */
	public function get_cloud_job( $token, $job_id );
}
