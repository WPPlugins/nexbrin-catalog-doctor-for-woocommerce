<?php
/**
 * REST helpers.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\Security\Capabilities;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Class Controller
 */
abstract class Controller {

	const NAMESPACE = 'catalog-doctor/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	abstract public function register();

	/**
	 * Permission callback.
	 *
	 * @return bool|WP_Error
	 */
	public function permissions_check() {
		if ( ! is_user_logged_in() || ! Capabilities::current_user_can_manage() ) {
			return new WP_Error(
				'catalog_doctor_forbidden',
				__( 'You do not have permission to manage Catalog Doctor.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * JSON body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	protected function json_params( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		return is_array( $params ) ? $params : array();
	}
}
