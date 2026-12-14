<?php
/**
 * Enqueue the React admin app on the Catalog Doctor screen only.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Admin;

use CatalogDoctor\Auth\Connection_State;
use CatalogDoctor\Settings\Settings_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Class Assets
 */
final class Assets {

	/**
	 * Settings.
	 *
	 * @var Settings_Repository
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings_Repository $settings Settings.
	 */
	public function __construct( Settings_Repository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue on plugin page only.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( 'woocommerce_page_nexbrin-catalog-doctor-for-woocommerce' !== $hook ) {
			return;
		}

		$handle     = 'catalog-doctor-admin';
		$asset_file = CATALOG_DOCTOR_PATH . 'assets/build/index.asset.php';
		$script     = CATALOG_DOCTOR_URL . 'assets/build/index.js';
		$style      = CATALOG_DOCTOR_URL . 'assets/build/index.css';
		$deps       = array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-data' );
		$version    = CATALOG_DOCTOR_VERSION;

		if ( is_readable( $asset_file ) ) {
			$asset   = require $asset_file;
			$deps    = isset( $asset['dependencies'] ) ? $asset['dependencies'] : $deps;
			$version = isset( $asset['version'] ) ? $asset['version'] : $version;
		}

		if ( is_readable( CATALOG_DOCTOR_PATH . 'assets/build/index.js' ) ) {
			$state = new Connection_State();

			wp_enqueue_script( $handle, $script, $deps, $version, true );
			wp_set_script_translations( $handle, 'nexbrin-catalog-doctor-for-woocommerce', CATALOG_DOCTOR_PATH . 'languages' );
			wp_localize_script(
				$handle,
				'catalogDoctorAdmin',
				array(
					'root'                => esc_url_raw( rest_url( 'catalog-doctor/v1/' ) ),
					'nonce'               => wp_create_nonce( 'wp_rest' ),
					'version'             => CATALOG_DOCTOR_VERSION,
					'adminUrl'            => esc_url_raw( admin_url() ),
					'mockMode'            => $this->settings->is_mock_mode(),
					'mockCompleteAllowed' => $this->settings->allows_mock_complete(),
					// Local connection state only — no Cloud call. Seeds the SPA so a
					// transient REST/nonce failure does not show a false “Not connected”.
					'initialConnection'   => array(
						'connection'            => $state->public_payload(),
						'mock_mode'             => $this->settings->is_mock_mode(),
						'mock_complete_allowed' => $this->settings->allows_mock_complete(),
						'legal'                 => array(
							'privacy_policy_url' => $this->settings->privacy_policy_url(),
							'terms_url'          => $this->settings->terms_url(),
							'app_url'            => $this->settings->app_url(),
						),
					),
				)
			);
		}

		if ( is_readable( CATALOG_DOCTOR_PATH . 'assets/build/index.css' ) ) {
			wp_enqueue_style( $handle, $style, array( 'wp-components' ), $version );
		}

		wp_enqueue_style(
			'catalog-doctor-admin-fallback',
			CATALOG_DOCTOR_URL . 'assets/css/admin.css',
			array(),
			CATALOG_DOCTOR_VERSION
		);
	}
}
