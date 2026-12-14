<?php
/**
 * Last inbound cloud callback result. Stored apart from connection credentials.
 *
 * @package CatalogDoctor
 * @since   0.2.1
 */

namespace CatalogDoctor\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Callback_Status
 *
 * @since 0.2.1
 */
final class Callback_Status {

	const OPTION_KEY = 'catalog_doctor_callback_status';

	/**
	 * Defaults.
	 *
	 * @since 0.2.1
	 * @return array<string, string>
	 */
	public static function defaults() {
		return array(
			'error' => '',
			'at'    => '',
		);
	}

	/**
	 * Current status.
	 *
	 * @since 0.2.1
	 * @return array<string, string>
	 */
	public function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Remember a result. Empty error means success.
	 *
	 * @since 0.2.1
	 * @param string $error Machine code.
	 * @return void
	 */
	public function record( $error ) {
		update_option(
			self::OPTION_KEY,
			array(
				'error' => sanitize_key( (string) $error ),
				'at'    => gmdate( 'c' ),
			),
			false
		);
	}

	/**
	 * Clear on disconnect / uninstall.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION_KEY );
	}
}
