<?php
/**
 * Encrypt store credentials at rest using WordPress salts.
 *
 * Prefers libsodium secretbox (cd2:), then AES-256-GCM (cd2g:). Legacy AES-256-CBC
 * payloads without a prefix are still readable and re-encrypted on the next write.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Encryption
 */
final class Encryption {

	const PREFIX_SODIUM = 'cd2:';

	const PREFIX_GCM = 'cd2g:';

	/**
	 * Whether the last decrypt of a non-empty payload failed.
	 *
	 * @var bool
	 */
	private static $decrypt_failed = false;

	/**
	 * Whether the last successful decrypt used a legacy CBC payload.
	 *
	 * @var bool
	 */
	private static $was_legacy = false;

	/**
	 * Encrypt a string for option storage.
	 *
	 * @param string $value Plaintext.
	 * @return string
	 */
	public static function encrypt( $value ) {
		$value = (string) $value;

		if ( '' === $value ) {
			return '';
		}

		$key = self::key();
		if ( '' === $key ) {
			return '';
		}

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $value, $nonce, self::sodium_key( $key ) );
			if ( is_string( $cipher ) ) {
				return self::PREFIX_SODIUM . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			}
		}

		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );
			if ( false !== $cipher && is_string( $tag ) && 16 === strlen( $tag ) ) {
				return self::PREFIX_GCM . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			}
		}

		return '';
	}

	/**
	 * Decrypt a stored string.
	 *
	 * @param string $value Encrypted payload.
	 * @return string
	 */
	public static function decrypt( $value ) {
		self::$decrypt_failed = false;
		self::$was_legacy     = false;
		$value                = (string) $value;

		if ( '' === $value ) {
			return '';
		}

		if ( 0 === strpos( $value, self::PREFIX_SODIUM ) ) {
			$plain = self::decrypt_sodium( substr( $value, strlen( self::PREFIX_SODIUM ) ) );
			if ( '' === $plain && self::$decrypt_failed ) {
				return '';
			}
			return $plain;
		}

		if ( 0 === strpos( $value, self::PREFIX_GCM ) ) {
			return self::decrypt_gcm( substr( $value, strlen( self::PREFIX_GCM ) ) );
		}

		$plain = self::decrypt_legacy_cbc( $value );
		if ( '' !== $plain && ! self::$decrypt_failed ) {
			self::$was_legacy = true;
		}

		return $plain;
	}

	/**
	 * Whether the most recent decrypt of a stored value failed.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public static function decrypt_failed() {
		return self::$decrypt_failed;
	}

	/**
	 * Whether the most recent successful decrypt used legacy CBC.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public static function was_legacy() {
		return self::$was_legacy;
	}

	/**
	 * Whether encryption can run (salts present and a cipher available).
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public static function is_available() {
		if ( '' === self::key() ) {
			return false;
		}

		return function_exists( 'sodium_crypto_secretbox' ) || function_exists( 'openssl_encrypt' );
	}

	/**
	 * Sodium secretbox decrypt.
	 *
	 * @since 0.2.1
	 * @param string $encoded Base64 nonce+cipher.
	 * @return string
	 */
	private static function decrypt_sodium( $encoded ) {
		$raw = base64_decode( (string) $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key = self::key();

		if ( false === $raw || '' === $key || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			self::$decrypt_failed = true;
			return '';
		}

		$nonce_len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		if ( strlen( $raw ) <= $nonce_len ) {
			self::$decrypt_failed = true;
			return '';
		}

		$nonce  = substr( $raw, 0, $nonce_len );
		$cipher = substr( $raw, $nonce_len );
		$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, self::sodium_key( $key ) );

		if ( ! is_string( $plain ) ) {
			self::$decrypt_failed = true;
			return '';
		}

		return $plain;
	}

	/**
	 * AES-GCM decrypt.
	 *
	 * @since 0.2.1
	 * @param string $encoded Base64 iv+tag+cipher.
	 * @return string
	 */
	private static function decrypt_gcm( $encoded ) {
		$raw = base64_decode( (string) $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key = self::key();

		if ( false === $raw || '' === $key || ! function_exists( 'openssl_decrypt' ) || strlen( $raw ) < 29 ) {
			self::$decrypt_failed = true;
			return '';
		}

		$iv     = substr( $raw, 0, 12 );
		$tag    = substr( $raw, 12, 16 );
		$cipher = substr( $raw, 28 );
		$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

		if ( false === $plain ) {
			self::$decrypt_failed = true;
			return '';
		}

		return $plain;
	}

	/**
	 * Legacy AES-256-CBC (no version prefix). Still accepted for migration.
	 *
	 * @since 0.2.1
	 * @param string $value Base64 payload.
	 * @return string
	 */
	private static function decrypt_legacy_cbc( $value ) {
		$raw = base64_decode( $value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key = self::key();

		if ( false === $raw || '' === $key || ! function_exists( 'openssl_decrypt' ) || strlen( $raw ) < 17 ) {
			self::$decrypt_failed = true;
			return '';
		}

		$iv     = substr( $raw, 0, 16 );
		$cipher = substr( $raw, 16 );
		$plain  = openssl_decrypt( $cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $plain ) {
			self::$decrypt_failed = true;
			return '';
		}

		return $plain;
	}

	/**
	 * Derive a 32-byte key from WordPress salts. No hardcoded fallback material.
	 *
	 * @return string
	 */
	private static function key() {
		$auth   = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$secure = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';

		if ( '' === $auth && '' === $secure ) {
			return '';
		}

		return hash( 'sha256', $auth . $secure, true );
	}

	/**
	 * Sodium key length from the hashed material.
	 *
	 * @since 0.2.1
	 * @param string $key Binary key.
	 * @return string
	 */
	private static function sodium_key( $key ) {
		$len = SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
		if ( strlen( $key ) === $len ) {
			return $key;
		}

		return substr( hash( 'sha256', $key, true ), 0, $len );
	}
}
