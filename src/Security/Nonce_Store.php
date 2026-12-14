<?php
/**
 * Replay cache for SaaS callback nonces. Stores hashes only.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Nonce_Store
 *
 * @since 0.2.0
 */
final class Nonce_Store {

	const OPTION_KEY = 'catalog_doctor_hmac_nonces';

	const LOCK_KEY = 'catalog_doctor_hmac_nonce_lock';

	const TTL = 600;

	const MAX_ENTRIES = 200;

	const LOCK_STALE_SECONDS = 5;

	/**
	 * Whether this nonce was already accepted and is still inside the replay window.
	 *
	 * @since 0.2.0
	 * @param string $nonce Nonce header.
	 * @return bool
	 */
	public function seen( $nonce ) {
		$hash = $this->hash( $nonce );
		$all  = $this->pruned();

		return isset( $all[ $hash ] );
	}

	/**
	 * Atomically claim a nonce. Returns false when it was already used.
	 *
	 * @since 0.2.1
	 * @param string $nonce Nonce header.
	 * @return bool
	 */
	public function claim( $nonce ) {
		$hash = $this->hash( $nonce );
		$got  = $this->acquire_lock();

		try {
			$all = $this->pruned();
			if ( isset( $all[ $hash ] ) ) {
				return false;
			}

			$all[ $hash ] = time() + self::TTL;

			if ( count( $all ) > self::MAX_ENTRIES ) {
				asort( $all );
				$all = array_slice( $all, -1 * self::MAX_ENTRIES, null, true );
			}

			update_option( self::OPTION_KEY, $all, false );

			return true;
		} finally {
			if ( $got ) {
				delete_option( self::LOCK_KEY );
			}
		}
	}

	/**
	 * Remember a nonce after a valid signature. Uses a short option lock.
	 *
	 * Prefer claim() for authorize paths.
	 *
	 * @since 0.2.0
	 * @param string $nonce Nonce header.
	 * @return void
	 */
	public function remember( $nonce ) {
		$this->claim( $nonce );
	}

	/**
	 * Drop the replay cache (disconnect / uninstall).
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION_KEY );
		delete_option( self::LOCK_KEY );
	}

	/**
	 * Hash a nonce so the option never stores the header value.
	 *
	 * @since 0.2.0
	 * @param string $nonce Nonce.
	 * @return string
	 */
	private function hash( $nonce ) {
		return hash( 'sha256', (string) $nonce );
	}

	/**
	 * Try to take the write lock. Locks older than 5 seconds are treated as stale.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	private function acquire_lock() {
		$deadline = microtime( true ) + 0.25;

		do {
			$existing = get_option( self::LOCK_KEY, false );
			if ( is_numeric( $existing ) && ( time() - (int) $existing ) > self::LOCK_STALE_SECONDS ) {
				delete_option( self::LOCK_KEY );
			}

			if ( add_option( self::LOCK_KEY, (string) time(), '', false ) ) {
				return true;
			}
			usleep( 5000 );
		} while ( microtime( true ) < $deadline );

		return false;
	}

	/**
	 * Stored hashes that have not expired.
	 *
	 * @since 0.2.0
	 * @return array<string, int>
	 */
	private function pruned() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$now = time();
		$out = array();

		foreach ( $stored as $hash => $expires ) {
			if ( ! is_string( $hash ) || ! is_numeric( $expires ) ) {
				continue;
			}
			if ( (int) $expires <= $now ) {
				continue;
			}
			$out[ $hash ] = (int) $expires;
		}

		return $out;
	}
}
