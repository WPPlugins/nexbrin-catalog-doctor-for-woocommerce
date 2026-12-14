<?php
/**
 * HTTPS client for Catalog Doctor Cloud. No outbound calls without a caller
 * that has already checked consent.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\API;

use CatalogDoctor\Security\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Class Http_Client
 */
final class Http_Client implements Client_Interface {

	/**
	 * API origin without trailing slash.
	 *
	 * @var string
	 */
	private $base_url;

	/**
	 * Constructor.
	 *
	 * @param string $base_url Base URL.
	 */
	public function __construct( $base_url ) {
		$this->base_url = untrailingslashit( (string) $base_url );
	}

	/**
	 * Create a one-time pairing session.
	 *
	 * @param array<string, mixed> $payload Store metadata.
	 * @return array<string, mixed>
	 */
	public function create_pairing_session( array $payload ) {
		return $this->request( 'POST', '/api/v1/stores/pairing', $payload );
	}

	/**
	 * Poll pairing session status.
	 *
	 * @param string $pairing_id Pairing id.
	 * @return array<string, mixed>
	 */
	public function get_pairing_status( $pairing_id ) {
		return $this->request( 'GET', '/api/v1/stores/pairing/' . rawurlencode( (string) $pairing_id ) );
	}

	/**
	 * Optional explicit connect after pairing (if the API requires it).
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return array<string, mixed>
	 */
	public function connect_store( array $payload ) {
		return $this->request( 'POST', '/api/v1/stores/connect', $payload );
	}

	/**
	 * Revoke the store credential remotely.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function disconnect_store( $token ) {
		return $this->request( 'POST', '/api/v1/stores/disconnect', array(), $token );
	}

	/**
	 * Sync normalized products.
	 *
	 * @param string               $token   Store token.
	 * @param array<string, mixed> $payload Products payload.
	 * @return array<string, mixed>
	 */
	public function sync_products( $token, array $payload ) {
		return $this->request( 'POST', '/api/v1/products/sync', $payload, $token, 60 );
	}

	/**
	 * Request a cloud scan.
	 *
	 * @param string               $token   Store token.
	 * @param array<string, mixed> $payload Payload.
	 * @return array<string, mixed>
	 */
	public function create_scan( $token, array $payload ) {
		return $this->request( 'POST', '/api/v1/scans', $payload, $token );
	}

	/**
	 * Get a cloud scan.
	 *
	 * @param string $token   Store token.
	 * @param string $scan_id Scan id.
	 * @return array<string, mixed>
	 */
	public function get_scan( $token, $scan_id ) {
		return $this->request( 'GET', '/api/v1/scans/' . rawurlencode( (string) $scan_id ), array(), $token );
	}

	/**
	 * Get cloud issues.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_issues( $token ) {
		return $this->request( 'GET', '/api/v1/issues', array(), $token );
	}

	/**
	 * Submit opt-in feedback on a stored Cloud scan / AI job.
	 *
	 * @param string               $token   Store token.
	 * @param string               $scan_id Scan / job id.
	 * @param array<string, mixed> $payload Allow-listed feedback payload.
	 * @return array<string, mixed>
	 */
	public function submit_scan_feedback( $token, $scan_id, array $payload ) {
		$path = '/api/v1/scans/' . rawurlencode( (string) $scan_id ) . '/feedback';

		return $this->request( 'POST', $path, $payload, $token );
	}

	/**
	 * Get entitlements. SaaS is the source of truth.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_entitlements( $token ) {
		return $this->request( 'GET', '/api/v1/account/entitlements', array(), $token );
	}

	/**
	 * Get account display data.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_account( $token ) {
		return $this->request( 'GET', '/api/v1/account', array(), $token );
	}

	/**
	 * Get usage counters.
	 *
	 * @param string $token Store token.
	 * @return array<string, mixed>
	 */
	public function get_usage( $token ) {
		return $this->request( 'GET', '/api/v1/account/usage', array(), $token );
	}

	/**
	 * Create a manual plugin cloud job.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param array<string, mixed> $payload Job payload.
	 * @return array<string, mixed>
	 */
	public function create_cloud_job( $token, array $payload ) {
		return $this->request( 'POST', '/api/v1/cloud/jobs', $payload, $token );
	}

	/**
	 * Tell SaaS the catalog push finished.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Counts and identity.
	 * @return array<string, mixed>
	 */
	public function signal_cloud_job_data_ready( $token, $job_id, array $payload ) {
		$path = '/api/v1/cloud/jobs/' . rawurlencode( (string) $job_id ) . '/data-ready';

		return $this->request( 'POST', $path, $payload, $token );
	}

	/**
	 * Confirm a results push was stored.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Ack payload.
	 * @return array<string, mixed>
	 */
	public function acknowledge_cloud_job( $token, $job_id, array $payload ) {
		$path = '/api/v1/cloud/jobs/' . rawurlencode( (string) $job_id ) . '/ack';

		return $this->request( 'POST', $path, $payload, $token );
	}

	/**
	 * Report a collect failure after the wake was accepted.
	 *
	 * @since 0.2.0
	 * @param string               $token   Store token.
	 * @param string               $job_id  Job id.
	 * @param array<string, mixed> $payload Error payload.
	 * @return array<string, mixed>
	 */
	public function fail_cloud_job( $token, $job_id, array $payload ) {
		$path = '/api/v1/cloud/jobs/' . rawurlencode( (string) $job_id ) . '/fail';

		return $this->request( 'POST', $path, $payload, $token );
	}

	/**
	 * Read one cloud job.
	 *
	 * @since 0.2.0
	 * @param string $token  Store token.
	 * @param string $job_id Job id.
	 * @return array<string, mixed>
	 */
	public function get_cloud_job( $token, $job_id ) {
		$path = '/api/v1/cloud/jobs/' . rawurlencode( (string) $job_id );

		return $this->request( 'GET', $path, array(), $token );
	}

	/**
	 * Perform an HTTPS JSON request.
	 *
	 * @param string               $method  HTTP method.
	 * @param string               $path    Path.
	 * @param array<string, mixed> $body    JSON body.
	 * @param string               $token   Optional store token.
	 * @param int                  $timeout Timeout in seconds.
	 * @return array<string, mixed>
	 */
	private function request( $method, $path, array $body = array(), $token = '', $timeout = 20 ) {
		if ( ! Consent::allows_outbound() ) {
			return Consent::denied_response();
		}

		if ( '' === $this->base_url ) {
			return array(
				'ok'      => false,
				'error'   => 'missing_api_base_url',
				'message' => __( 'Catalog Doctor API URL is not configured.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		if ( 0 !== strpos( $this->base_url, 'https://' ) && ! $this->allow_insecure_local() ) {
			return array(
				'ok'      => false,
				'error'   => 'https_required',
				'message' => __( 'Catalog Doctor Cloud requires HTTPS.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		$args = array(
			'method'  => $method,
			'timeout' => max( 1, (int) $timeout ),
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);

		if ( '' !== $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}

		if ( ! empty( $body ) && 'GET' !== $method ) {
			$args['body'] = wp_json_encode( $body );
		}

		$url      = $this->base_url . $path;
		$response = wp_safe_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'error'   => 'http_error',
				'message' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$data['ok']          = $code >= 200 && $code < 300;
		$data['http_status'] = $code;

		if ( ! $data['ok'] && empty( $data['error'] ) ) {
			$data['error'] = 'api_error';
		}

		return $data;
	}

	/**
	 * Allow http://localhost during development.
	 *
	 * @return bool
	 */
	private function allow_insecure_local() {
		return (bool) apply_filters( 'catalog_doctor_allow_insecure_api', false );
	}
}
