<?php
/**
 * WooCommerce log channel for cloud jobs. Never includes secrets or catalog rows.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cloud_Logger
 *
 * @since 0.2.0
 */
final class Cloud_Logger {

	const CHANNEL = 'catalog-doctor-cloud';

	/**
	 * Info line.
	 *
	 * @since 0.2.0
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Scalar context.
	 * @return void
	 */
	public static function info( $message, array $context = array() ) {
		self::write( 'info', $message, $context );
	}

	/**
	 * Error line.
	 *
	 * @since 0.2.0
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Scalar context.
	 * @return void
	 */
	public static function error( $message, array $context = array() ) {
		self::write( 'error', $message, $context );
	}

	/**
	 * Write one line to the WooCommerce logger when it is available.
	 *
	 * @since 0.2.0
	 * @param string               $level   Level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 * @return void
	 */
	private static function write( $level, $message, array $context ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$blocked = array( 'store_token', 'callback_secret', 'signature', 'products', 'issues' );
		$parts   = array();

		foreach ( $context as $key => $value ) {
			if ( in_array( (string) $key, $blocked, true ) || ! is_scalar( $value ) ) {
				continue;
			}
			$parts[] = (string) $key . '=' . (string) $value;
		}

		$line = (string) $message;
		if ( ! empty( $parts ) ) {
			$line .= ' ' . implode( ' ', $parts );
		}

		wc_get_logger()->log(
			$level,
			$line,
			array(
				'source' => self::CHANNEL,
			)
		);
	}
}
