<?php
/**
 * Choose mock or HTTP SaaS client from configuration.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\API;

use CatalogDoctor\Settings\Settings_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Class Client_Factory
 */
final class Client_Factory {

	/**
	 * Build a client.
	 *
	 * @param Settings_Repository $settings Settings.
	 * @return Client_Interface
	 */
	public static function make( Settings_Repository $settings ) {
		if ( $settings->is_mock_mode() && class_exists( Mock_Client::class ) ) {
			return new Mock_Client( $settings );
		}

		return new Http_Client( $settings->api_base_url() );
	}
}
