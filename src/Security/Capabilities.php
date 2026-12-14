<?php
/**
 * Capability helpers.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Capabilities
 */
final class Capabilities {

	/**
	 * Capability required to use Catalog Doctor admin and REST.
	 *
	 * @return string
	 */
	public static function manage() {
		/**
		 * Filter the capability required to manage Catalog Doctor.
		 *
		 * @param string $capability Default manage_woocommerce.
		 */
		return apply_filters( 'catalog_doctor_manage_capability', 'manage_woocommerce' );
	}

	/**
	 * Whether the current user can manage Catalog Doctor.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::manage() );
	}
}
