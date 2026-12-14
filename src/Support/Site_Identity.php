<?php
/**
 * Stable per-site identifier (not a secret).
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Site_Identity
 */
final class Site_Identity {

	const OPTION_KEY = 'catalog_doctor_site_uuid';

	/**
	 * Return the existing site UUID, creating one if needed.
	 *
	 * @return string
	 */
	public static function uuid() {
		$uuid = get_option( self::OPTION_KEY );

		if ( ! is_string( $uuid ) || '' === $uuid ) {
			$uuid = wp_generate_uuid4();
			update_option( self::OPTION_KEY, $uuid, false );
		}

		return $uuid;
	}
}
