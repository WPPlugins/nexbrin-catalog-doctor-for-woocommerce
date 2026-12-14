<?php
/**
 * Connection and consent state.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Auth;

use CatalogDoctor\Security\Encryption;
use CatalogDoctor\Support\Callback_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Class Connection_State
 */
final class Connection_State {

	const OPTION_KEY = 'catalog_doctor_connection';

	/**
	 * Default connection payload.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'consent_at'         => '',
			'connected'          => false,
			'store_token'        => '',
			'callback_secret'    => '',
			'account_email'      => '',
			'store_name'         => '',
			'plan_label'         => '',
			'pairing_id'         => '',
			'pairing_code'       => '',
			'pairing_url'        => '',
			'pairing_expires_at' => '',
			'disconnected_at'    => '',
		);
	}

	/**
	 * Get connection state.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Public connection payload (never includes the raw token).
	 *
	 * @return array<string, mixed>
	 */
	public function public_payload() {
		$state     = $this->all();
		$reconnect = $this->needs_reconnect();
		$callback  = ( new Callback_Status() )->get();

		return array(
			'consent_at'          => $state['consent_at'],
			'connected'           => (bool) $state['connected'] && ! $reconnect,
			'account_email'       => $state['account_email'],
			'store_name'          => $state['store_name'],
			'plan_label'          => $state['plan_label'],
			'pairing_id'          => $state['pairing_id'],
			'pairing_code'        => $state['pairing_code'],
			'pairing_url'         => $state['pairing_url'],
			'pairing_expires_at'  => $state['pairing_expires_at'],
			'has_credential'      => '' !== $this->get_store_token(),
			'callback_ready'      => '' !== $this->get_callback_secret(),
			'reconnect_required'  => $reconnect,
			'last_callback_error' => (string) $callback['error'],
			'last_callback_at'    => (string) $callback['at'],
		);
	}

	/**
	 * Stored ciphertext could not be decrypted. The merchant must connect again.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public function needs_reconnect() {
		$token = (string) $this->all()['store_token'];

		if ( '' === $token ) {
			return false;
		}

		$plain = Encryption::decrypt( $token );

		return '' === $plain && Encryption::decrypt_failed();
	}

	/**
	 * Remember the last inbound callback result. An empty error clears it.
	 *
	 * Stored in catalog_doctor_callback_status, not the connection option.
	 *
	 * @since 0.2.1
	 * @param string $error Machine code, or empty on success.
	 * @return void
	 */
	public function record_callback_result( $error ) {
		( new Callback_Status() )->record( $error );
	}

	/**
	 * Merge and save.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	public function update( array $values ) {
		$merged = wp_parse_args( $values, $this->all() );
		update_option( self::OPTION_KEY, $merged, false );

		return $merged;
	}

	/**
	 * Record explicit cloud consent.
	 *
	 * @return void
	 */
	public function record_consent() {
		$this->update(
			array(
				'consent_at' => gmdate( 'c' ),
			)
		);
	}

	/**
	 * Whether the merchant has consented to cloud communication.
	 *
	 * @return bool
	 */
	public function has_consent() {
		return '' !== (string) $this->all()['consent_at'];
	}

	/**
	 * Store an encrypted store credential.
	 *
	 * @param string $token Plaintext token.
	 * @return bool False when encryption is unavailable.
	 */
	public function set_store_token( $token ) {
		$token = (string) $token;
		if ( '' === $token ) {
			$this->update( array( 'store_token' => '' ) );
			return true;
		}

		if ( ! Encryption::is_available() ) {
			return false;
		}

		$encoded = Encryption::encrypt( $token );
		if ( '' === $encoded ) {
			return false;
		}

		$this->update( array( 'store_token' => $encoded ) );
		return true;
	}

	/**
	 * Get the decrypted store credential. Migrates legacy CBC on read.
	 *
	 * @return string
	 */
	public function get_store_token() {
		return $this->decrypt_and_migrate( 'store_token' );
	}

	/**
	 * Store an encrypted callback secret. SaaS uses this to sign inbound wakes.
	 *
	 * @since 0.2.0
	 * @param string $secret Plaintext secret.
	 * @return bool False when encryption is unavailable.
	 */
	public function set_callback_secret( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			$this->update( array( 'callback_secret' => '' ) );
			return true;
		}

		if ( ! Encryption::is_available() ) {
			return false;
		}

		$encoded = Encryption::encrypt( $secret );
		if ( '' === $encoded ) {
			return false;
		}

		$this->update( array( 'callback_secret' => $encoded ) );
		return true;
	}

	/**
	 * Decrypted callback secret. Empty when the store has not paired with this protocol.
	 *
	 * @since 0.2.0
	 * @return string
	 */
	public function get_callback_secret() {
		return $this->decrypt_and_migrate( 'callback_secret' );
	}

	/**
	 * Decrypt a stored field and re-encrypt legacy CBC payloads.
	 *
	 * @since 0.2.1
	 * @param string $field Option field.
	 * @return string
	 */
	private function decrypt_and_migrate( $field ) {
		$cipher = (string) $this->all()[ $field ];
		$plain  = Encryption::decrypt( $cipher );

		if ( '' !== $plain && Encryption::was_legacy() && Encryption::is_available() ) {
			$fresh = Encryption::encrypt( $plain );
			if ( '' !== $fresh && $fresh !== $cipher ) {
				$this->update( array( $field => $fresh ) );
			}
		}

		return $plain;
	}

	/**
	 * Clear pairing fields.
	 *
	 * @return void
	 */
	public function clear_pairing() {
		$this->update(
			array(
				'pairing_id'         => '',
				'pairing_code'       => '',
				'pairing_url'        => '',
				'pairing_expires_at' => '',
			)
		);
	}

	/**
	 * Disconnect locally after remote revoke.
	 *
	 * @return void
	 */
	public function disconnect_local() {
		$this->update(
			array(
				'consent_at'         => '',
				'connected'          => false,
				'store_token'        => '',
				'callback_secret'    => '',
				'account_email'      => '',
				'store_name'         => '',
				'plan_label'         => '',
				'pairing_id'         => '',
				'pairing_code'       => '',
				'pairing_url'        => '',
				'pairing_expires_at' => '',
				'disconnected_at'    => gmdate( 'c' ),
			)
		);
	}
}
