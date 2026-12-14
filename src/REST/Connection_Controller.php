<?php
/**
 * Connection, consent, pairing, disconnect.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\Auth\Auth_Interface;
use CatalogDoctor\Auth\Pairing_Auth;
use CatalogDoctor\Settings\Settings_Repository;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Connection_Controller
 */
final class Connection_Controller extends Controller {

	/**
	 * Auth.
	 *
	 * @var Auth_Interface
	 */
	private $auth;

	/**
	 * Settings.
	 *
	 * @var Settings_Repository
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Auth_Interface      $auth     Auth.
	 * @param Settings_Repository $settings Settings.
	 */
	public function __construct( Auth_Interface $auth, Settings_Repository $settings ) {
		$this->auth     = $auth;
		$this->settings = $settings;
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
					'/connection',
					array(
						array(
							'methods'             => 'GET',
							'callback'            => array( $this, 'get_connection' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
						array(
							'methods'             => 'DELETE',
							'callback'            => array( $this, 'disconnect' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/connection/consent',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'consent' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/connection/pairing',
					array(
						array(
							'methods'             => 'POST',
							'callback'            => array( $this, 'start_pairing' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
						array(
							'methods'             => 'GET',
							'callback'            => array( $this, 'refresh_pairing' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/connection/pairing/mock-complete',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'mock_complete' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);
			}
		);
	}

	/**
	 * Current connection (no secrets).
	 *
	 * @return WP_REST_Response
	 */
	public function get_connection() {
		return new WP_REST_Response(
			array(
				'connection'            => $this->auth->state()->public_payload(),
				'mock_mode'             => $this->settings->is_mock_mode(),
				'mock_complete_allowed' => $this->settings->allows_mock_complete(),
				'legal'                 => array(
					'privacy_policy_url' => $this->settings->privacy_policy_url(),
					'terms_url'          => $this->settings->terms_url(),
					'app_url'            => $this->settings->app_url(),
				),
			),
			200
		);
	}

	/**
	 * Record explicit consent. Does not call the SaaS by itself.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function consent( WP_REST_Request $request ) {
		$body = $this->json_params( $request );

		$consent = isset( $body['consent'] ) ? $body['consent'] : false;
		if ( true !== $consent && 1 !== $consent && '1' !== $consent && 'true' !== $consent ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'consent_required',
					'message' => __( 'You must explicitly agree before Catalog Doctor can connect to the cloud service.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$this->auth->state()->record_consent();

		return $this->get_connection();
	}

	/**
	 * Start pairing after consent.
	 *
	 * @return WP_REST_Response
	 */
	public function start_pairing() {
		if ( ! $this->auth->state()->has_consent() ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'consent_required',
					'message' => __( 'Consent is required before connecting.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				400
			);
		}

		$result = $this->auth->start_connection();
		$status = ! empty( $result['ok'] ) ? 200 : 400;

		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Poll pairing.
	 *
	 * @return WP_REST_Response
	 */
	public function refresh_pairing() {
		$result = $this->auth->refresh_connection();
		$status = ! empty( $result['ok'] ) ? 200 : 400;

		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Complete mock pairing in development.
	 *
	 * @return WP_REST_Response
	 */
	public function mock_complete() {
		if ( ! $this->settings->allows_mock_complete() || ! $this->auth instanceof Pairing_Auth ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'error' => 'not_mock',
				),
				400
			);
		}

		$result = $this->auth->complete_mock_pairing();
		$status = ! empty( $result['ok'] ) ? 200 : 400;

		return new WP_REST_Response( $result, $status );
	}

	/**
	 * Disconnect and stop outbound cloud use. Local diagnostics remain.
	 *
	 * @return WP_REST_Response
	 */
	public function disconnect() {
		$result = $this->auth->disconnect();

		return new WP_REST_Response( $result, 200 );
	}
}
