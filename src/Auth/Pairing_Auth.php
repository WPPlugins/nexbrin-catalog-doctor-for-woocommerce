<?php
/**
 * One-time pairing-code authentication (V1). OAuth can implement Auth_Interface later.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Auth;

use CatalogDoctor\API\Client_Interface;
use CatalogDoctor\API\Cloud_Job_Store;
use CatalogDoctor\API\Mock_Client;
use CatalogDoctor\REST\Controller;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\Security\Encryption;
use CatalogDoctor\Security\Inbound_Rate_Limit;
use CatalogDoctor\Security\Nonce_Store;
use CatalogDoctor\Settings\Settings_Repository;
use CatalogDoctor\Support\Callback_Status;
use CatalogDoctor\Support\Site_Identity;

defined( 'ABSPATH' ) || exit;

/**
 * Class Pairing_Auth
 */
final class Pairing_Auth implements Auth_Interface {

	/**
	 * API client.
	 *
	 * @var Client_Interface
	 */
	private $client;

	/**
	 * Settings.
	 *
	 * @var Settings_Repository
	 */
	private $settings;

	/**
	 * Connection store.
	 *
	 * @var Connection_State
	 */
	private $state;

	/**
	 * Constructor.
	 *
	 * @param Client_Interface    $client   Client.
	 * @param Settings_Repository $settings Settings.
	 */
	public function __construct( Client_Interface $client, Settings_Repository $settings ) {
		$this->client   = $client;
		$this->settings = $settings;
		$this->state    = new Connection_State();
	}

	/**
	 * {@inheritdoc}
	 */
	public function start_connection() {
		if ( ! Consent::allows_outbound() ) {
			return Consent::denied_response();
		}

		if ( ! Encryption::is_available() ) {
			return array(
				'ok'      => false,
				'error'   => 'encryption_unavailable',
				'message' => __( 'Catalog Doctor cannot store connection secrets because WordPress salts are missing. Add AUTH_KEY and SECURE_AUTH_KEY, then try again.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		if ( $this->is_connected() ) {
			return array(
				'ok'      => false,
				'error'   => 'already_connected',
				'message' => __( 'Disconnect Catalog Doctor before starting a new connection.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		$payload = array(
			'store_url'  => home_url( '/' ),
			'store_name' => get_bloginfo( 'name' ),
			'site_uuid'  => Site_Identity::uuid(),
		);

		if ( function_exists( 'rest_url' ) ) {
			$payload['callback_base_url'] = untrailingslashit( rest_url( Controller::NAMESPACE ) );
		}

		$response = $this->client->create_pairing_session( $payload );

		if ( empty( $response['ok'] ) ) {
			return $response;
		}

		$this->state->update(
			array(
				'pairing_id'         => isset( $response['pairing_id'] ) ? sanitize_text_field( (string) $response['pairing_id'] ) : '',
				'pairing_code'       => isset( $response['pairing_code'] ) ? sanitize_text_field( (string) $response['pairing_code'] ) : '',
				'pairing_url'        => isset( $response['pairing_url'] ) ? esc_url_raw( (string) $response['pairing_url'] ) : '',
				'pairing_expires_at' => isset( $response['expires_at'] ) ? sanitize_text_field( (string) $response['expires_at'] ) : '',
			)
		);

		return array_merge(
			array( 'ok' => true ),
			$this->state->public_payload()
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function refresh_connection() {
		$state      = $this->state->all();
		$pairing_id = (string) $state['pairing_id'];

		if ( '' === $pairing_id || $this->is_connected() ) {
			if ( $this->is_connected() ) {
				$this->state->clear_pairing();
			}

			return array_merge( array( 'ok' => true ), $this->state->public_payload() );
		}

		$expires = strtotime( (string) $state['pairing_expires_at'] );
		if ( $expires && $expires < time() ) {
			$this->state->clear_pairing();

			return array_merge(
				array(
					'ok'      => false,
					'error'   => 'pairing_expired',
					'message' => __( 'That connection code expired. Start again.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				$this->state->public_payload()
			);
		}

		if ( ! Consent::allows_outbound() ) {
			return Consent::denied_response();
		}

		$response = $this->client->get_pairing_status( $pairing_id );

		if ( empty( $response['ok'] ) ) {
			if ( $this->pairing_gone( $response ) ) {
				$this->state->clear_pairing();
			}
			return $response;
		}

		if ( isset( $response['status'] ) && in_array( (string) $response['status'], array( 'expired', 'not_found' ), true ) ) {
			$this->state->clear_pairing();
			return array_merge(
				array(
					'ok'      => false,
					'error'   => 'pairing_expired',
					'message' => __( 'That connection code expired. Start again.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				$this->state->public_payload()
			);
		}

		if ( isset( $response['status'] ) && 'completed' === $response['status'] && ! empty( $response['store_token'] ) ) {
			if ( ! $this->state->set_store_token( (string) $response['store_token'] ) ) {
				return array(
					'ok'      => false,
					'error'   => 'encryption_unavailable',
					'message' => __( 'Catalog Doctor could not encrypt the store credential. Check AUTH_KEY and SECURE_AUTH_KEY, then pair again.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				);
			}
			$this->persist_callback_secret( $response );
			$this->state->update(
				array(
					'connected'     => true,
					'account_email' => isset( $response['account_email'] ) ? sanitize_email( (string) $response['account_email'] ) : '',
					'store_name'    => isset( $response['store_name'] ) ? sanitize_text_field( (string) $response['store_name'] ) : get_bloginfo( 'name' ),
					'plan_label'    => isset( $response['plan_label'] ) ? sanitize_text_field( (string) $response['plan_label'] ) : '',
				)
			);
			$this->state->clear_pairing();
		}

		return array_merge( array( 'ok' => true ), $this->state->public_payload() );
	}

	/**
	 * Development helper: complete mock pairing without a real SaaS.
	 *
	 * @return array<string, mixed>
	 */
	public function complete_mock_pairing() {
		if ( ! $this->settings->allows_mock_complete() || ! class_exists( Mock_Client::class ) || ! $this->client instanceof Mock_Client ) {
			return array(
				'ok'      => false,
				'error'   => 'not_mock',
				'message' => __( 'Mock pairing is only available when the mock API is enabled.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		$pairing_id = (string) $this->state->all()['pairing_id'];
		$response   = $this->client->complete_mock_pairing( $pairing_id );

		if ( empty( $response['ok'] ) ) {
			return $response;
		}

		return $this->refresh_connection();
	}

	/**
	 * {@inheritdoc}
	 */
	public function disconnect() {
		$token = $this->state->get_store_token();

		if ( '' !== $token ) {
			$this->client->disconnect_store( $token );
		}

		$this->state->disconnect_local();
		( new Cloud_Job_Store() )->clear();
		( new Nonce_Store() )->clear();
		( new Inbound_Rate_Limit() )->clear();
		( new Callback_Status() )->clear();

		return array_merge(
			array( 'ok' => true ),
			$this->state->public_payload()
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_connected() {
		return (bool) $this->state->all()['connected'] && '' !== $this->state->get_store_token();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_store_token() {
		return $this->state->get_store_token();
	}

	/**
	 * Connection state helper.
	 *
	 * @return Connection_State
	 */
	public function state() {
		return $this->state;
	}

	/**
	 * Whether SaaS says this pairing is gone (not a transient network error).
	 *
	 * @since 0.2.1
	 * @param array<string, mixed> $response Pairing status response.
	 * @return bool
	 */
	private function pairing_gone( array $response ) {
		$error = isset( $response['error'] ) ? sanitize_key( (string) $response['error'] ) : '';
		$http  = isset( $response['http_status'] ) ? (int) $response['http_status'] : 0;

		if ( in_array( $http, array( 404, 410 ), true ) ) {
			return true;
		}

		return in_array( $error, array( 'pairing_expired', 'expired', 'not_found', 'pairing_not_found' ), true );
	}

	/**
	 * Persist callback_secret from a completed pairing payload. Missing or malformed secrets are ignored.
	 *
	 * @since 0.2.0
	 * @param array<string, mixed> $response Pairing status.
	 * @return void
	 */
	private function persist_callback_secret( array $response ) {
		if ( ! isset( $response['callback_secret'] ) || ! is_string( $response['callback_secret'] ) ) {
			$this->state->set_callback_secret( '' );
			return;
		}

		$secret = $response['callback_secret'];
		if ( strlen( $secret ) < 16 || strlen( $secret ) > 255 || preg_match( '/\s/', $secret ) ) {
			$this->state->set_callback_secret( '' );
			return;
		}

		$this->state->set_callback_secret( $secret );
	}
}
