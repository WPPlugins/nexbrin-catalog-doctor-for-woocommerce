<?php
/**
 * Replaceable authentication strategy.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Auth;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Auth_Interface
 */
interface Auth_Interface {

	/**
	 * Start a connection attempt after consent.
	 *
	 * @return array<string, mixed>
	 */
	public function start_connection();

	/**
	 * Poll or complete an in-progress connection.
	 *
	 * @return array<string, mixed>
	 */
	public function refresh_connection();

	/**
	 * Revoke credentials and stop outbound cloud use.
	 *
	 * @return array<string, mixed>
	 */
	public function disconnect();

	/**
	 * Whether a store credential is active.
	 *
	 * @return bool
	 */
	public function is_connected();

	/**
	 * Store-scoped access token, if any.
	 *
	 * @return string
	 */
	public function get_store_token();

	/**
	 * Connection state for admin/REST display.
	 *
	 * @return Connection_State
	 */
	public function state();
}
