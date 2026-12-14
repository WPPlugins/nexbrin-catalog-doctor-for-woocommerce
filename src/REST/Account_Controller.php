<?php
/**
 * Account, entitlements, usage, optional cloud issues. SaaS is source of truth.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\API\Client_Interface;
use CatalogDoctor\API\Cloud_Job_Service;
use CatalogDoctor\API\Cloud_Job_Store;
use CatalogDoctor\Auth\Auth_Interface;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\Settings\Settings_Repository;
use CatalogDoctor\Support\Cloud_Feedback;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Account_Controller
 */
final class Account_Controller extends Controller {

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
	 * Settings.
	 *
	 * @var Settings_Repository
	 */
	private $settings;

	/**
	 * Cloud jobs.
	 *
	 * @var Cloud_Job_Service
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param Auth_Interface         $auth     Auth.
	 * @param Client_Interface       $client   Client.
	 * @param Settings_Repository    $settings Settings.
	 * @param Cloud_Job_Service|null $jobs     Cloud jobs.
	 */
	public function __construct( Auth_Interface $auth, Client_Interface $client, Settings_Repository $settings, $jobs = null ) {
		$this->auth     = $auth;
		$this->client   = $client;
		$this->settings = $settings;
		$this->jobs     = $jobs instanceof Cloud_Job_Service ? $jobs : new Cloud_Job_Service( $auth, $client );
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::NAMESPACE,
					'/account',
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, 'account' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/account/entitlements',
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, 'entitlements' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/account/usage',
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, 'usage' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/cloud/issues',
					array(
						'methods'             => 'GET',
						'callback'            => array( $this, 'cloud_issues' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/cloud/sync',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'sync' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/cloud/scans/(?P<id>[A-Za-z0-9._-]+)/feedback',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'feedback' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);
			}
		);
	}

	/**
	 * Account display data.
	 *
	 * @return WP_REST_Response
	 */
	public function account() {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'connected' => false,
					'account'   => null,
				),
				200
			);
		}

		$response = $this->client->get_account( $this->auth->get_store_token() );
		$this->sync_connection_display_meta( $response );

		return new WP_REST_Response(
			array(
				'connected' => true,
				'account'   => $response,
			),
			200
		);
	}

	/**
	 * Entitlements from SaaS. Display only — never used to lock local features.
	 *
	 * @return WP_REST_Response
	 */
	public function entitlements() {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'connected'    => false,
					'plan'         => null,
					'entitlements' => new \stdClass(),
				),
				200
			);
		}

		$response = $this->client->get_entitlements( $this->auth->get_store_token() );
		$this->sync_connection_display_meta( $response );

		$payload = is_array( $response ) ? $response : array();
		unset( $payload['connected'] );
		$payload['connected'] = true;

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Usage.
	 *
	 * @return WP_REST_Response
	 */
	public function usage() {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'connected' => false,
					'usage'     => null,
				),
				200
			);
		}

		$usage = $this->client->get_usage( $this->auth->get_store_token() );
		if ( ! is_array( $usage ) ) {
			$usage = array();
		}
		unset( $usage['connected'] );
		$usage['connected'] = true;

		return new WP_REST_Response( $usage, 200 );
	}

	/**
	 * Cloud issues tagged as source=cloud. Prefer the last pushed result.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function cloud_issues( WP_REST_Request $request ) {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'connected' => false,
					'issues'    => array(),
				),
				200
			);
		}

		$store = $this->jobs->store();
		$live  = rest_sanitize_boolean( $request->get_param( 'live' ) );
		if ( ! $live && $store->has_display_payload() ) {
			return new WP_REST_Response( $store->dashboard_payload(), 200 );
		}

		$response = $this->client->get_issues( $this->auth->get_store_token() );
		$raw      = isset( $response['issues'] ) && is_array( $response['issues'] ) ? $response['issues'] : array();
		$issues   = Cloud_Job_Store::sanitize_issues( $raw );

		$bands = array( 'critical', 'poor', 'needs_attention', 'good', 'excellent' );
		$band  = isset( $response['band'] ) ? (string) $response['band'] : '';
		if ( ! in_array( $band, $bands, true ) ) {
			$band = '';
		}

		$score = null;
		if ( isset( $response['score'] ) && is_numeric( $response['score'] ) ) {
			$score = max( 0, min( 100, (int) $response['score'] ) );
		}

		$findings = 0;
		if ( isset( $response['findings'] ) ) {
			$findings = (int) $response['findings'];
		} else {
			foreach ( $issues as $issue ) {
				$findings += isset( $issue['affected_products'] ) ? (int) $issue['affected_products'] : 0;
			}
		}

		$scan_id = Cloud_Feedback::job_id_from_issues( $response );

		$fingerprint = '';
		if ( isset( $response['fingerprint'] ) ) {
			$fingerprint = sanitize_text_field( (string) $response['fingerprint'] );
		}

		$payload = array(
			'connected'         => true,
			'ok'                => ! empty( $response['ok'] ),
			'error'             => isset( $response['error'] ) ? (string) $response['error'] : '',
			'message'           => isset( $response['message'] ) ? (string) $response['message'] : '',
			'issues'            => $issues,
			'score'             => $score,
			'band'              => $band,
			'findings'          => $findings,
			'products_analyzed' => isset( $response['products_analyzed'] ) ? (int) $response['products_analyzed'] : 0,
			'scan_id'           => $scan_id,
			'fingerprint'       => $fingerprint,
			'result_source'     => 'fallback',
		);

		if ( ! empty( $response['ok'] ) && ! $store->is_in_flight() ) {
			$store->save_display(
				(string) $store->get()['job_id'],
				array(
					'issues'            => $issues,
					'score'             => $score,
					'band'              => $band,
					'findings'          => $findings,
					'products_analyzed' => $payload['products_analyzed'],
					'scan_id'           => $scan_id,
					'fingerprint'       => $fingerprint,
					'message'           => $payload['message'],
					'apply_mode'        => 'manual',
				),
				'fallback'
			);
		}

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Opt-in feedback on a Cloud AI analysis. Does not lock local scans.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function feedback( WP_REST_Request $request ) {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'consent_required',
					'message' => __( 'Connect Catalog Doctor before sending analysis feedback.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$scan_id = Cloud_Feedback::sanitize_scan_id( $request->get_param( 'id' ) );
		if ( '' === $scan_id ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'invalid_scan_id',
					'message' => __( 'Missing cloud analysis id.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$body    = $this->json_params( $request );
		$helpful = Cloud_Feedback::parse_helpful( $body );

		if ( null === $helpful ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'invalid_helpful',
					'message' => __( 'Choose whether the analysis was helpful.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$unknown = Cloud_Feedback::unknown_reasons( $body );
		if ( ! empty( $unknown ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'invalid_reasons',
					'message' => __( 'Choose a listed reason, or leave reasons empty.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$payload  = Cloud_Feedback::payload( $body );
		$response = $this->client->submit_scan_feedback( $this->auth->get_store_token(), $scan_id, $payload );
		$ack      = Cloud_Feedback::sanitize_ack( $response );
		$status   = ! empty( $ack['ok'] ) ? 200 : 400;

		return new WP_REST_Response( $ack, $status );
	}

	/**
	 * Conservative product sync after connection.
	 *
	 * @return WP_REST_Response
	 */
	public function sync() {
		if ( ! Consent::allows_outbound() ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'consent_required',
				),
				400
			);
		}

		$result = $this->jobs->start_manual();
		$status = 200;
		if ( empty( $result['ok'] ) ) {
			$status = ( isset( $result['error'] ) && 'job_in_progress' === $result['error'] ) ? 409 : 400;
		}

		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Persist Cloud display fields locally (plan_label from entitlements/account).
	 * Does not lock local features — labels only.
	 *
	 * @param array<string, mixed>|mixed $response Cloud payload.
	 * @return void
	 */
	private function sync_connection_display_meta( $response ) {
		if ( ! is_array( $response ) || ! method_exists( $this->auth, 'state' ) ) {
			return;
		}

		$updates = array();

		if ( ! empty( $response['plan_label'] ) ) {
			$updates['plan_label'] = sanitize_text_field( (string) $response['plan_label'] );
		}
		if ( ! empty( $response['account_email'] ) ) {
			$updates['account_email'] = sanitize_email( (string) $response['account_email'] );
		}
		if ( ! empty( $response['store_name'] ) ) {
			$updates['store_name'] = sanitize_text_field( (string) $response['store_name'] );
		}

		if ( empty( $updates ) ) {
			return;
		}

		$this->auth->state()->update( $updates );
	}
}
