<?php
/**
 * Local scan REST routes. These never call Catalog Doctor Cloud.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\Diagnostics\Local_Scan_Job;
use CatalogDoctor\Diagnostics\Local_Scan_Service;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Scan_Controller
 */
final class Scan_Controller extends Controller {

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::NAMESPACE,
					'/scans/local',
					array(
						array(
							'methods'             => 'GET',
							'callback'            => array( $this, 'latest' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
						array(
							'methods'             => 'POST',
							'callback'            => array( $this, 'create' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/scans/local/status',
					array(
						array(
							'methods'             => 'GET',
							'callback'            => array( $this, 'status' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
					)
				);
			}
		);
	}

	/**
	 * Latest local scan.
	 *
	 * @return WP_REST_Response
	 */
	public function latest() {
		$scan = ( new Local_Scan_Service() )->last();

		return new WP_REST_Response(
			array(
				'scan' => $scan,
			),
			200
		);
	}

	/**
	 * Run a local scan.
	 *
	 * @return WP_REST_Response
	 */
	public function create() {
		$job = new Local_Scan_Job();

		return new WP_REST_Response( $job->enqueue(), 202 );
	}

	/**
	 * Polled local-scan status.
	 *
	 * @since 0.2.1
	 * @return WP_REST_Response
	 */
	public function status() {
		return new WP_REST_Response( ( new Local_Scan_Job() )->status_payload(), 200 );
	}
}
