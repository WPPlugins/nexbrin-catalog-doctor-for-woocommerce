<?php
/**
 * Placeholder OAuth strategy. Not used in V1. Pairing_Auth is the default.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Class OAuth_Auth
 */
final class OAuth_Auth implements Auth_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function start_connection() {
		return array(
			'ok'      => false,
			'error'   => 'oauth_not_implemented',
			'message' => __( 'OAuth connection is not available in this version. Use pairing codes.', 'nexbrin-catalog-doctor-for-woocommerce' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function refresh_connection() {
		return $this->start_connection();
	}

	/**
	 * {@inheritdoc}
	 */
	public function disconnect() {
		return array( 'ok' => true );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_connected() {
		return false;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_store_token() {
		return '';
	}

	/**
	 * {@inheritdoc}
	 */
	public function state() {
		return new Connection_State();
	}
}
