<?php
/**
 * Cloud consent gate. Fail closed: no outbound calls without recorded consent.
 *
 * @package CatalogDoctor
 * @since 0.1.0
 */

namespace CatalogDoctor\Security;

use CatalogDoctor\Auth\Connection_State;

defined( 'ABSPATH' ) || exit;

/**
 * Class Consent
 *
 * @since 0.1.0
 */
final class Consent {

	/**
	 * Whether the merchant has authorized Catalog Doctor Cloud communication.
	 *
	 * @since 0.1.0
	 * @return bool
	 */
	public static function allows_outbound() {
		$state = new Connection_State();
		return $state->has_consent();
	}

	/**
	 * Denied payload for API/REST callers.
	 *
	 * @since 0.1.0
	 * @return array<string, mixed>
	 */
	public static function denied_response() {
		return array(
			'ok'      => false,
			'error'   => 'consent_required',
			'message' => __( 'Catalog Doctor Cloud requires explicit consent before sending store or catalog data.', 'nexbrin-catalog-doctor-for-woocommerce' ),
		);
	}
}
