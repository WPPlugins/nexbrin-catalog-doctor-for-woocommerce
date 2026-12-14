<?php
/**
 * Allow-listed Cloud AI analysis feedback. Never includes the AI narrative.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cloud_Feedback
 */
final class Cloud_Feedback {

	const PRODUCT_ID  = 'catalog-doctor-woocommerce';
	const COMMENT_MAX = 500;

	/**
	 * Reasons allowed when the analysis was helpful.
	 *
	 * @var array<int, string>
	 */
	const HELPFUL_REASONS = array( 'accurate', 'actionable' );

	/**
	 * Reasons allowed when the analysis was not helpful.
	 *
	 * @var array<int, string>
	 */
	const UNHELPFUL_REASONS = array(
		'missing_context',
		'incorrect_conclusion',
		'too_generic',
		'unsafe_or_misleading',
	);

	/**
	 * Parse the helpful flag. Null means missing or invalid.
	 *
	 * @param array<string, mixed> $raw Raw input.
	 * @return bool|null
	 */
	public static function parse_helpful( array $raw ) {
		if ( ! array_key_exists( 'helpful', $raw ) ) {
			return null;
		}

		$value = $raw['helpful'];

		if ( true === $value || 1 === $value || '1' === $value || 'true' === $value ) {
			return true;
		}

		if ( false === $value || 0 === $value || '0' === $value || 'false' === $value ) {
			return false;
		}

		return null;
	}

	/**
	 * Allow-listed reasons for a helpful flag.
	 *
	 * @param bool $helpful Whether the analysis was helpful.
	 * @return array<int, string>
	 */
	public static function allowed_reasons( $helpful ) {
		return $helpful ? self::HELPFUL_REASONS : self::UNHELPFUL_REASONS;
	}

	/**
	 * Unknown reason keys in the raw payload (after sanitize_key).
	 *
	 * @param array<string, mixed> $raw Raw input.
	 * @return array<int, string>
	 */
	public static function unknown_reasons( array $raw ) {
		$helpful = self::parse_helpful( $raw );
		if ( null === $helpful ) {
			return array();
		}

		$reasons = isset( $raw['reasons'] ) && is_array( $raw['reasons'] ) ? $raw['reasons'] : array();
		$allowed = self::allowed_reasons( $helpful );
		$unknown = array();

		foreach ( $reasons as $reason ) {
			$key = sanitize_key( (string) $reason );
			if ( '' === $key ) {
				continue;
			}

			if ( ! in_array( $key, $allowed, true ) ) {
				$unknown[] = $key;
			}
		}

		return array_values( array_unique( $unknown ) );
	}

	/**
	 * Sanitize a Cloud scan / job id.
	 *
	 * @param mixed $scan_id Raw id.
	 * @return string
	 */
	public static function sanitize_scan_id( $scan_id ) {
		$scan_id = sanitize_text_field( (string) $scan_id );

		if ( ! preg_match( '/^[A-Za-z0-9._-]{1,128}$/', $scan_id ) ) {
			return '';
		}

		return $scan_id;
	}

	/**
	 * Job id from a Cloud issues payload. Prefer scan_id, then id. Never invent one.
	 *
	 * @param array<string, mixed> $response Issues response.
	 * @return string
	 */
	public static function job_id_from_issues( array $response ) {
		$scan_id = '';

		if ( array_key_exists( 'scan_id', $response ) ) {
			$scan_id = self::sanitize_scan_id( $response['scan_id'] );
		}

		if ( '' === $scan_id && array_key_exists( 'id', $response ) ) {
			$scan_id = self::sanitize_scan_id( $response['id'] );
		}

		return $scan_id;
	}

	/**
	 * Build the outbound Cloud payload. Does not include summary, suggestions, or prompts.
	 *
	 * @param array<string, mixed> $raw Raw merchant input.
	 * @return array<string, mixed>
	 */
	public static function payload( array $raw ) {
		$helpful = self::parse_helpful( $raw );
		$helpful = (bool) $helpful;

		$fingerprint = '';
		if ( isset( $raw['fingerprint'] ) ) {
			$fingerprint = sanitize_text_field( (string) $raw['fingerprint'] );
			$fingerprint = self::clip( $fingerprint, 128 );
		}

		return array(
			'product_id'  => self::PRODUCT_ID,
			'site_uuid'   => Site_Identity::uuid(),
			'fingerprint' => $fingerprint,
			'helpful'     => $helpful,
			'reasons'     => self::sanitize_reasons( isset( $raw['reasons'] ) ? $raw['reasons'] : array(), $helpful ),
			'comment'     => self::sanitize_comment( isset( $raw['comment'] ) ? $raw['comment'] : '' ),
		);
	}

	/**
	 * Strip Cloud ack down to safe display fields.
	 *
	 * @param array<string, mixed> $response Cloud response.
	 * @return array<string, mixed>
	 */
	public static function sanitize_ack( array $response ) {
		$out = array(
			'ok' => ! empty( $response['ok'] ),
		);

		if ( isset( $response['error'] ) && '' !== (string) $response['error'] ) {
			$out['error'] = sanitize_key( (string) $response['error'] );
		}

		if ( isset( $response['message'] ) && '' !== (string) $response['message'] ) {
			$out['message'] = sanitize_text_field( wp_strip_all_tags( (string) $response['message'] ) );
		}

		if ( isset( $response['feedback_id'] ) && '' !== (string) $response['feedback_id'] ) {
			$out['feedback_id'] = sanitize_text_field( (string) $response['feedback_id'] );
		}

		return $out;
	}

	/**
	 * Keep only allow-listed reason keys.
	 *
	 * @param mixed $reasons Raw reasons.
	 * @param bool  $helpful Helpful flag.
	 * @return array<int, string>
	 */
	private static function sanitize_reasons( $reasons, $helpful ) {
		if ( ! is_array( $reasons ) ) {
			return array();
		}

		$allowed = self::allowed_reasons( $helpful );
		$out     = array();

		foreach ( $reasons as $reason ) {
			$key = sanitize_key( (string) $reason );
			if ( '' === $key || ! in_array( $key, $allowed, true ) || in_array( $key, $out, true ) ) {
				continue;
			}

			$out[] = $key;
		}

		return $out;
	}

	/**
	 * Strip HTML and cap comment length.
	 *
	 * @param mixed $comment Raw comment.
	 * @return string
	 */
	private static function sanitize_comment( $comment ) {
		$text = sanitize_text_field( wp_strip_all_tags( (string) $comment ) );

		return self::clip( $text, self::COMMENT_MAX );
	}

	/**
	 * Clip a string to a maximum number of characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max length.
	 * @return string
	 */
	private static function clip( $text, $max ) {
		$max = (int) $max;

		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $text, 0, $max );
		}

		return substr( $text, 0, $max );
	}
}
