<?php
/**
 * Machine routes SaaS calls. Authenticated with HMAC, not a WordPress session.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\API\Cloud_Job_Service;
use CatalogDoctor\Auth\Connection_State;
use CatalogDoctor\Security\Callback_Signature;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\Security\Inbound_Rate_Limit;
use CatalogDoctor\Security\Nonce_Store;
use CatalogDoctor\Support\Cloud_Logger;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cloud_Job_Controller
 *
 * @since 0.2.0
 */
final class Cloud_Job_Controller extends Controller {

	/**
	 * Jobs.
	 *
	 * @var Cloud_Job_Service
	 */
	private $jobs;

	/**
	 * Nonces.
	 *
	 * @var Nonce_Store
	 */
	private $nonces;

	/**
	 * Collect rate limit.
	 *
	 * @var Inbound_Rate_Limit
	 */
	private $rates;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 * @param Cloud_Job_Service       $jobs   Jobs.
	 * @param Nonce_Store|null        $nonces Nonces.
	 * @param Inbound_Rate_Limit|null $rates  Rates.
	 */
	public function __construct( Cloud_Job_Service $jobs, $nonces = null, $rates = null ) {
		$this->jobs   = $jobs;
		$this->nonces = $nonces instanceof Nonce_Store ? $nonces : new Nonce_Store();
		$this->rates  = $rates instanceof Inbound_Rate_Limit ? $rates : new Inbound_Rate_Limit();
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_filter( 'rest_request_after_callbacks', array( $this, 'envelope_machine_errors' ), 10, 3 );

		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::NAMESPACE,
					'/cloud/jobs/collect',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'collect' ),
						'permission_callback' => array( $this, 'machine_permissions' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/cloud/jobs/(?P<job_id>[0-9a-fA-F-]{36})/results',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'results' ),
						'permission_callback' => array( $this, 'machine_permissions' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/cloud/jobs/current',
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, 'current' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);
			}
		);
	}

	/**
	 * HMAC permission check. Cookie/nonce/manage_woocommerce are not used.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function machine_permissions( WP_REST_Request $request ) {
		$failure = $this->authorize( $request );
		if ( null === $failure ) {
			return true;
		}

		return new WP_Error(
			$failure['error'],
			$failure['message'],
			array(
				'status' => $failure['status'],
			)
		);
	}

	/**
	 * Accept a catalog collect and return 202 before the push runs.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function collect( WP_REST_Request $request ) {
		$body = $this->decode_body( $request );
		if ( $body instanceof WP_REST_Response ) {
			return $body;
		}

		$job_id = isset( $body['job_id'] ) ? (string) $body['job_id'] : '';
		if ( ! $this->rates->allow( $job_id ) ) {
			Cloud_Logger::error( 'collect rate limited', array( 'job_id' => $job_id ) );
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'rate_limited',
					'message' => __( 'Too many cloud collect requests for this store.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				429
			);
		}

		$result = $this->jobs->accept_wake( $body );
		$code   = isset( $result['status_code'] ) ? (int) $result['status_code'] : 202;
		unset( $result['status_code'] );

		return new WP_REST_Response( $result, $code );
	}

	/**
	 * Store a results push.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function results( WP_REST_Request $request ) {
		$body = $this->decode_body( $request );
		if ( $body instanceof WP_REST_Response ) {
			return $body;
		}

		$result = $this->jobs->receive_results( (string) $request->get_param( 'job_id' ), $body );
		$code   = isset( $result['status_code'] ) ? (int) $result['status_code'] : 200;
		unset( $result['status_code'] );

		return new WP_REST_Response( $result, $code );
	}

	/**
	 * Last job summary for the merchant UI.
	 *
	 * @since 0.2.0
	 * @return WP_REST_Response
	 */
	public function current() {
		$this->jobs->recover_stale();
		return new WP_REST_Response( $this->jobs->public_job(), 200 );
	}

	/**
	 * Rewrite machine-route WP_Error responses into the Cloud envelope.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Response|WP_Error $response Response.
	 * @param array<string, mixed>      $handler  Handler.
	 * @param WP_REST_Request           $request  Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function envelope_machine_errors( $response, $handler, $request ) {
		unset( $handler );

		if ( ! $response instanceof WP_Error || ! $request instanceof WP_REST_Request ) {
			return $response;
		}

		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/' . self::NAMESPACE . '/cloud/jobs' ) ) {
			return $response;
		}

		$data   = $response->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 401;

		return new WP_REST_Response(
			array(
				'ok'      => false,
				'error'   => $response->get_error_code(),
				'message' => $response->get_error_message(),
			),
			$status
		);
	}

	/**
	 * Canonical REST path SaaS must sign. No scheme, host, or query string.
	 *
	 * Uses rest_url() so subdirectory installs and plain permalinks match callback_base_url.
	 *
	 * @since 0.2.1
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function canonical_target( WP_REST_Request $request ) {
		$route = '/' . ltrim( (string) $request->get_route(), '/' );

		if ( function_exists( 'rest_url' ) ) {
			$parts = wp_parse_url( rest_url( ltrim( $route, '/' ) ) );
			$path  = is_array( $parts ) && ! empty( $parts['path'] ) ? (string) $parts['path'] : '';
			$query = is_array( $parts ) && isset( $parts['query'] ) ? (string) $parts['query'] : '';

			if ( '' !== $query ) {
				$args = array();
				wp_parse_str( $query, $args );
				if ( ! empty( $args['rest_route'] ) ) {
					return $path . '?rest_route=' . $args['rest_route'];
				}
			}

			if ( '' !== $path ) {
				return $path;
			}
		}

		$prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';

		return '/' . trim( $prefix, '/' ) . $route;
	}

	/**
	 * Authorize one inbound call.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|null Failure, or null when authorized.
	 */
	private function authorize( WP_REST_Request $request ) {
		$state = new Connection_State();

		if ( ! $this->https_allowed() ) {
			$state->record_callback_result( 'https_required' );
			return $this->failure( 403, 'https_required', __( 'Catalog Doctor cloud callbacks require HTTPS.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( ! Consent::allows_outbound() ) {
			$state->record_callback_result( 'consent_required' );
			return $this->failure( 403, 'consent_required', __( 'Catalog Doctor Cloud requires explicit consent before sending store or catalog data.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$secret = $state->get_callback_secret();
		if ( ! $state->all()['connected'] || '' === $state->get_store_token() || '' === $secret ) {
			$state->record_callback_result( 'not_connected' );
			return $this->failure( 403, 'not_connected', __( 'Connect Catalog Doctor before accepting a cloud scan.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$path = self::canonical_target( $request );
		$code = Callback_Signature::verify(
			$secret,
			(string) $request->get_header( 'x-nexbrin-timestamp' ),
			(string) $request->get_header( 'x-nexbrin-nonce' ),
			(string) $request->get_header( 'x-nexbrin-signature' ),
			(string) $request->get_header( 'x-nexbrin-product' ),
			(string) $request->get_method(),
			$path,
			(string) $request->get_body()
		);

		if ( true !== $code ) {
			$state->record_callback_result( (string) $code );
			$this->rate_limited_reject_log( (string) $code, (string) $request->get_method() );
			return $this->failure( 401, (string) $code, __( 'Catalog Doctor rejected the cloud callback signature.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$nonce = (string) $request->get_header( 'x-nexbrin-nonce' );
		if ( ! $this->nonces->claim( $nonce ) ) {
			// Signature matched but nonce was already claimed — usually host/edge
			// double-delivery of an accepted collect/results call. Keep the prior
			// success (or last real error); do not overwrite Connection with
			// replayed_nonce. Cloud treats this as idempotent; still return 401.
			return $this->failure( 401, 'replayed_nonce', __( 'Catalog Doctor rejected a reused cloud callback.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}
		$state->record_callback_result( '' );

		return null;
	}

	/**
	 * Log signature failures at most once per five minutes.
	 *
	 * @since 0.2.1
	 * @param string $code   Error code.
	 * @param string $method HTTP method.
	 * @return void
	 */
	private function rate_limited_reject_log( $code, $method ) {
		$key  = 'catalog_doctor_callback_reject_log';
		$last = (int) get_transient( $key );
		$now  = time();

		if ( $last > 0 && ( $now - $last ) < 300 ) {
			return;
		}

		set_transient( $key, $now, 300 );
		Cloud_Logger::error(
			'callback rejected',
			array(
				'error'  => $code,
				'method' => $method,
			)
		);
	}

	/**
	 * HTTPS, unless a local development filter allows cleartext callbacks.
	 *
	 * @since 0.2.0
	 * @return bool
	 */
	private function https_allowed() {
		if ( function_exists( 'is_ssl' ) && is_ssl() ) {
			return true;
		}

		$home = function_exists( 'home_url' ) ? (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) : '';
		if ( 'https' === $home && $this->forwarded_https() ) {
			return true;
		}

		/**
		 * Allow HTTP callbacks for local development only.
		 *
		 * @since 0.2.0
		 * @param bool $allowed Default false. Production stays HTTPS-only.
		 */
		return (bool) apply_filters( 'catalog_doctor_allow_insecure_callbacks', false );
	}

	/**
	 * First X-Forwarded-Proto value, trusted only when the site home URL is HTTPS.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	private function forwarded_https() {
		if ( empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
			return false;
		}

		$proto = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) );
		$first = strtolower( trim( strtok( $proto, ',' ) ) );

		return 'https' === $first;
	}

	/**
	 * JSON object body, or a 422 response.
	 *
	 * @since 0.2.0
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_REST_Response
	 */
	private function decode_body( WP_REST_Request $request ) {
		$data = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $data ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'invalid_body',
					'message' => __( 'Cloud job body must be a JSON object.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				422
			);
		}

		return $data;
	}

	/**
	 * Error row for the permission callback.
	 *
	 * @since 0.2.0
	 * @param int    $status  HTTP status.
	 * @param string $error   Machine code.
	 * @param string $message Human text.
	 * @return array<string, mixed>
	 */
	private function failure( $status, $error, $message ) {
		return array(
			'status'  => (int) $status,
			'error'   => (string) $error,
			'message' => (string) $message,
		);
	}
}
