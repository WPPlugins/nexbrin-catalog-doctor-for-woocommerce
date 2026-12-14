<?php
/**
 * Settings REST.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\API\Mock\Plans;
use CatalogDoctor\Settings\Settings_Repository;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings_Controller
 */
final class Settings_Controller extends Controller {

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
	 * {@inheritdoc}
	 */
	public function register() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::NAMESPACE,
					'/settings',
					array(
						array(
							'methods'             => 'GET',
							'callback'            => array( $this, 'get_settings' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
						array(
							'methods'             => 'POST',
							'callback'            => array( $this, 'update_settings' ),
							'permission_callback' => array( $this, 'permissions_check' ),
						),
					)
				);
			}
		);
	}

	/**
	 * Get settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return new WP_REST_Response(
			array(
				'settings'            => $this->settings->all(),
				'mock_mode'           => $this->settings->is_mock_mode(),
				'debug'               => $this->settings->is_debug(),
				'api_base_editable'   => false,
				'environment'         => Settings_Repository::environment_type(),
				'using_staging_hosts' => Settings_Repository::environment_uses_staging_hosts(),
			),
			200
		);
	}

	/**
	 * Update settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ) {
		$body = $this->json_params( $request );

		if ( ! $this->settings->is_debug() ) {
			unset( $body['mock_mode'], $body['mock_plan'] );
		}

		unset(
			$body['api_base_url'],
			$body['privacy_policy_url'],
			$body['terms_url'],
			$body['app_url'],
			$body['environment'],
			$body['using_staging_hosts']
		);

		if ( isset( $body['mock_mode'] ) ) {
			$body['mock_mode'] = (bool) $body['mock_mode'];
		}
		if ( isset( $body['mock_plan'] ) ) {
			if ( class_exists( Plans::class ) ) {
				$body['mock_plan'] = Plans::normalize( (string) $body['mock_plan'] );
			} else {
				unset( $body['mock_plan'], $body['mock_mode'] );
			}
		}

		if ( isset( $body['sync_drafts_private'] ) ) {
			$body['sync_drafts_private'] = (bool) $body['sync_drafts_private'];
		}

		$updated = $this->settings->update( $body );

		return new WP_REST_Response(
			array(
				'settings'  => $updated,
				'mock_mode' => $this->settings->is_mock_mode(),
			),
			200
		);
	}
}
