<?php
/**
 * Admin menu.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Admin;

use CatalogDoctor\Security\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Class Menu
 */
final class Menu {

	/**
	 * Register.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CATALOG_DOCTOR_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the Catalog Doctor screen under WooCommerce.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Nexbrin Catalog Doctor', 'nexbrin-catalog-doctor-for-woocommerce' ),
			__( 'Nexbrin Catalog Doctor', 'nexbrin-catalog-doctor-for-woocommerce' ),
			Capabilities::manage(),
			'nexbrin-catalog-doctor-for-woocommerce',
			array( $this, 'render' )
		);
	}

	/**
	 * Settings link next to Activate/Deactivate on the Plugins screen.
	 *
	 * @since 0.2.2
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public function action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}

		$url = add_query_arg(
			array(
				'page' => 'nexbrin-catalog-doctor-for-woocommerce',
				'tab'  => 'settings',
			),
			admin_url( 'admin.php' )
		);

		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $url ),
				esc_html__( 'Settings', 'nexbrin-catalog-doctor-for-woocommerce' )
			)
		);

		return $links;
	}

	/**
	 * App mount point.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access Catalog Doctor.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		echo '<div class="wrap catalog-doctor-wrap">';
		echo '<div id="catalog-doctor-admin"></div>';
		echo '</div>';
	}
}
