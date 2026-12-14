<?php
/**
 * HMAC for SaaS → plugin cloud-job callbacks.
 *
 * Base string (METHOD is uppercase):
 * {timestamp}.{nonce}.{METHOD}.{raw_path_with_query}.{sha256_hex(raw_body)}
 *
 * Signature: lowercase hex HMAC-SHA256(callback_secret, base_string).
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\Security;

use CatalogDoctor\Support\Cloud_Feedback;

defined( 'ABSPATH' ) || exit;

/**
 * Class Callback_Signature
 *
 * @since 0.2.0
 */
final class Callback_Signature {

	const MAX_SKEW_SECONDS = 300;

	/**
	 * Build the exact string SaaS must sign.
	 *
	 * @since 0.2.0
	 * @param string $timestamp      Unix seconds, as sent.
	 * @param string $nonce          Nonce, as sent.
	 * @param string $method         HTTP method (uppercased).
	 * @param string $path_and_query Path and query beginning with /, no scheme or host.
	 * @param string $raw_body       Exact request body bytes.
	 * @return string
	 */
	public static function base_string( $timestamp, $nonce, $method, $path_and_query, $raw_body ) {
		return $timestamp . '.' . $nonce . '.' . strtoupper( (string) $method ) . '.' . $path_and_query . '.' . hash( 'sha256', (string) $raw_body );
	}

	/**
	 * Sign a base string.
	 *
	 * @since 0.2.0
	 * @param string $secret      Callback secret.
	 * @param string $base_string Base string.
	 * @return string Lowercase hex.
	 */
	public static function sign( $secret, $base_string ) {
		return hash_hmac( 'sha256', (string) $base_string, (string) $secret );
	}

	/**
	 * Verify a callback. Does not check consent, nonce reuse, or rate limits.
	 *
	 * @since 0.2.0
	 * @param string   $secret         Callback secret.
	 * @param string   $timestamp      X-Nexbrin-Timestamp.
	 * @param string   $nonce          X-Nexbrin-Nonce.
	 * @param string   $signature      X-Nexbrin-Signature.
	 * @param string   $product        X-Nexbrin-Product.
	 * @param string   $method         HTTP method.
	 * @param string   $path_and_query Raw request target.
	 * @param string   $raw_body       Raw body.
	 * @param int|null $now            Unix time override.
	 * @return true|string True, or a machine error code.
	 */
	public static function verify( $secret, $timestamp, $nonce, $signature, $product, $method, $path_and_query, $raw_body, $now = null ) {
		if ( '' === (string) $secret ) {
			return 'missing_callback_secret';
		}

		if ( Cloud_Feedback::PRODUCT_ID !== (string) $product ) {
			return 'invalid_product';
		}

		$timestamp = (string) $timestamp;
		if ( ! preg_match( '/^[0-9]{10,12}$/', $timestamp ) ) {
			return 'invalid_timestamp';
		}

		$now = null === $now ? time() : (int) $now;
		if ( abs( $now - (int) $timestamp ) > self::MAX_SKEW_SECONDS ) {
			return 'expired_timestamp';
		}

		$nonce = (string) $nonce;
		if ( strlen( $nonce ) < 16 || strlen( $nonce ) > 128 ) {
			return 'invalid_nonce';
		}

		$path_and_query = (string) $path_and_query;
		if ( '' === $path_and_query || '/' !== $path_and_query[0] ) {
			return 'invalid_signature';
		}

		$signature = strtolower( trim( (string) $signature ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $signature ) ) {
			return 'invalid_signature';
		}

		$expected = self::sign(
			$secret,
			self::base_string( $timestamp, $nonce, $method, $path_and_query, $raw_body )
		);

		if ( ! hash_equals( $expected, $signature ) ) {
			return 'invalid_signature';
		}

		return true;
	}
}
