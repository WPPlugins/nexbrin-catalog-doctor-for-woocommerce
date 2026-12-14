<?php
/**
 * Last SaaS cloud job and the issues payload shown on the dashboard.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\API;

use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Support\Cloud_Feedback;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cloud_Job_Store
 *
 * @since 0.2.0
 */
final class Cloud_Job_Store {

	const OPTION_KEY = 'catalog_doctor_cloud_job';

	const COLLECTING_DEADLINE = 2400;

	const ISSUE_CAP = 200;

	/**
	 * Empty job.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'job_id'            => '',
			'idempotency_key'   => '',
			'trigger'           => '',
			'type'              => '',
			'status'            => '',
			'products_count'    => 0,
			'scan_id'           => '',
			'score'             => null,
			'band'              => '',
			'findings'          => 0,
			'products_analyzed' => 0,
			'fingerprint'       => '',
			'apply_mode'        => 'manual',
			'error'             => '',
			'message'           => '',
			'issues'            => array(),
			'has_issues'        => false,
			'result_source'     => '',
			'accepted_at'       => '',
			'updated_at'        => '',
		);
	}

	/**
	 * Stored job, including the issues cache.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args( $stored, self::defaults() );
	}

	/**
	 * Merge and save. Does not drop omitted keys.
	 *
	 * Status can_advance applies only when the job_id is unchanged. A new job id
	 * must use start() instead.
	 *
	 * @since 0.2.0
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	public function update( array $values ) {
		$current = $this->get();

		// Only start() may change job_id once a job is stored.
		if ( isset( $values['job_id'] ) && '' !== (string) $current['job_id'] ) {
			if ( '' !== (string) $values['job_id']
				&& strtolower( (string) $values['job_id'] ) !== strtolower( (string) $current['job_id'] ) ) {
				return $current;
			}
			unset( $values['job_id'] );
		}

		if ( isset( $values['status'] ) && ! self::can_advance( (string) $current['status'], (string) $values['status'] ) ) {
			unset( $values['status'] );
		}

		if ( empty( $values ) ) {
			return $current;
		}

		$merged               = array_merge( $current, $values );
		$merged['updated_at'] = gmdate( 'c' );
		update_option( self::OPTION_KEY, $merged, false );

		return $merged;
	}

	/**
	 * Replace the active job record for a new wake or manual sync.
	 *
	 * Resets status to accepted and clears error fields. Keeps the last display
	 * payload (score, issues) until a new result arrives.
	 *
	 * @since 0.2.1
	 * @param string               $job_id Job id.
	 * @param array<string, mixed> $fields Extra fields (trigger, type, idempotency_key).
	 * @return array<string, mixed>
	 */
	public function start( $job_id, array $fields = array() ) {
		$current = $this->get();
		$display = array(
			'score'             => $current['score'],
			'band'              => $current['band'],
			'findings'          => $current['findings'],
			'products_analyzed' => $current['products_analyzed'],
			'fingerprint'       => $current['fingerprint'],
			'apply_mode'        => $current['apply_mode'],
			'issues'            => $current['issues'],
			'has_issues'        => $current['has_issues'],
			'result_source'     => $current['result_source'],
			'scan_id'           => $current['scan_id'],
		);

		$next = array_merge(
			self::defaults(),
			$display,
			array(
				'job_id'         => (string) $job_id,
				'status'         => 'accepted',
				'products_count' => 0,
				'error'          => '',
				'message'        => '',
				'accepted_at'    => gmdate( 'c' ),
				'updated_at'     => gmdate( 'c' ),
			),
			$fields
		);

		$next['job_id']         = (string) $job_id;
		$next['status']         = 'accepted';
		$next['products_count'] = 0;
		$next['error']          = '';
		$next['message']        = '';
		$next['accepted_at']    = gmdate( 'c' );
		$next['updated_at']     = gmdate( 'c' );

		update_option( self::OPTION_KEY, $next, false );
		Sync_Service::clear_progress_unless_job( (string) $job_id );

		return $next;
	}

	/**
	 * Status may stay the same or move forward. A finished job never returns to processing.
	 *
	 * @since 0.2.1
	 * @param string $from Current status.
	 * @param string $to   Next status.
	 * @return bool
	 */
	public static function can_advance( $from, $to ) {
		$from = sanitize_key( (string) $from );
		$to   = sanitize_key( (string) $to );

		if ( $from === $to || '' === $from ) {
			return true;
		}

		$terminal = array( 'completed', 'failed', 'quota_blocked', 'expired', 'cancelled', 'unreachable' );
		$active   = array( 'accepted', 'collecting', 'processing', 'delivering' );

		if ( in_array( $from, $terminal, true ) ) {
			return ! in_array( $to, $active, true );
		}

		if ( in_array( $to, $terminal, true ) ) {
			return true;
		}

		$rank = array(
			''           => 0,
			'accepted'   => 1,
			'collecting' => 2,
			'processing' => 3,
			'delivering' => 4,
		);

		$from_rank = isset( $rank[ $from ] ) ? $rank[ $from ] : 0;
		$to_rank   = isset( $rank[ $to ] ) ? $rank[ $to ] : 0;

		return $to_rank > $from_rank;
	}

	/**
	 * Remove the stored job and issues.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * True while this store is still inside the collecting deadline.
	 *
	 * Statuses: accepted, collecting, processing, delivering.
	 *
	 * @since 0.2.0
	 * @param int|null $now Unix time.
	 * @return bool
	 */
	public function is_in_flight( $now = null ) {
		$job = $this->get();
		if ( ! in_array( $job['status'], array( 'accepted', 'collecting', 'processing', 'delivering' ), true ) ) {
			return false;
		}

		$accepted = strtotime( (string) $job['accepted_at'] );
		if ( ! $accepted ) {
			$accepted = strtotime( (string) $job['updated_at'] );
		}
		if ( ! $accepted ) {
			return false;
		}

		$now = null === $now ? time() : (int) $now;

		return ( $now - $accepted ) < self::COLLECTING_DEADLINE;
	}

	/**
	 * Whether the dashboard has a cloud result to show.
	 *
	 * @since 0.2.0
	 * @return bool
	 */
	public function has_display_payload() {
		return ! empty( $this->get()['has_issues'] );
	}

	/**
	 * Job summary for wp-admin polling. No issues blob and no secrets.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public function public_summary() {
		$job = $this->get();

		return array(
			'job_id'            => (string) $job['job_id'],
			'trigger'           => (string) $job['trigger'],
			'type'              => (string) $job['type'],
			'status'            => (string) $job['status'],
			'products_count'    => (int) $job['products_count'],
			'scan_id'           => (string) $job['scan_id'],
			'score'             => is_numeric( $job['score'] ) ? (int) $job['score'] : null,
			'band'              => (string) $job['band'],
			'findings'          => (int) $job['findings'],
			'products_analyzed' => (int) $job['products_analyzed'],
			'error'             => (string) $job['error'],
			'message'           => (string) $job['message'],
			'apply_mode'        => (string) $job['apply_mode'],
			'updated_at'        => (string) $job['updated_at'],
		);
	}

	/**
	 * Dashboard payload matching the admin cloud-issues response.
	 *
	 * @since 0.2.0
	 * @return array<string, mixed>
	 */
	public function dashboard_payload() {
		$job = $this->get();

		return array(
			'connected'         => true,
			'ok'                => true,
			'error'             => '',
			'message'           => (string) $job['message'],
			'issues'            => isset( $job['issues'] ) && is_array( $job['issues'] ) ? $job['issues'] : array(),
			'score'             => is_numeric( $job['score'] ) ? (int) $job['score'] : null,
			'band'              => (string) $job['band'],
			'findings'          => (int) $job['findings'],
			'products_analyzed' => (int) $job['products_analyzed'],
			'scan_id'           => (string) $job['scan_id'],
			'fingerprint'       => (string) $job['fingerprint'],
			'result_source'     => (string) $job['result_source'],
			'job_id'            => (string) $job['job_id'],
			'job_status'        => (string) $job['status'],
		);
	}

	/**
	 * Store a completed analysis for display. Does not apply product edits.
	 *
	 * @since 0.2.0
	 * @param string               $job_id Job id.
	 * @param array<string, mixed> $payload Result fields.
	 * @param string               $source  push or fallback.
	 * @return array<string, mixed>
	 */
	public function save_display( $job_id, array $payload, $source ) {
		$issues = self::sanitize_issues( isset( $payload['issues'] ) && is_array( $payload['issues'] ) ? $payload['issues'] : array() );
		$score  = null;
		if ( isset( $payload['score'] ) && is_numeric( $payload['score'] ) ) {
			$score = max( 0, min( 100, (int) $payload['score'] ) );
		}

		$bands = array( 'critical', 'poor', 'needs_attention', 'good', 'excellent' );
		$band  = isset( $payload['band'] ) ? (string) $payload['band'] : '';
		if ( ! in_array( $band, $bands, true ) ) {
			$band = '';
		}

		$findings = isset( $payload['findings'] ) ? (int) $payload['findings'] : 0;
		if ( ! isset( $payload['findings'] ) ) {
			$findings = 0;
			foreach ( $issues as $issue ) {
				$findings += isset( $issue['affected_products'] ) ? (int) $issue['affected_products'] : 0;
			}
		}

		$apply_mode = isset( $payload['apply_mode'] ) ? sanitize_key( (string) $payload['apply_mode'] ) : 'manual';
		if ( '' === $apply_mode ) {
			$apply_mode = 'manual';
		}

		return $this->update(
			array(
				'job_id'            => '' !== (string) $job_id ? (string) $job_id : (string) $this->get()['job_id'],
				'status'            => 'completed',
				'scan_id'           => Cloud_Feedback::sanitize_scan_id( isset( $payload['scan_id'] ) ? $payload['scan_id'] : '' ),
				'score'             => $score,
				'band'              => $band,
				'findings'          => $findings,
				'products_analyzed' => isset( $payload['products_analyzed'] ) ? (int) $payload['products_analyzed'] : 0,
				'fingerprint'       => isset( $payload['fingerprint'] ) ? sanitize_text_field( (string) $payload['fingerprint'] ) : '',
				'apply_mode'        => $apply_mode,
				'error'             => '',
				'message'           => isset( $payload['message'] ) ? sanitize_text_field( (string) $payload['message'] ) : '',
				'issues'            => $issues,
				'has_issues'        => true,
				'result_source'     => sanitize_key( (string) $source ),
			)
		);
	}

	/**
	 * Record a non-success job status without clearing the previous issues cache.
	 *
	 * @since 0.2.0
	 * @param string $job_id  Job id.
	 * @param string $status  Status.
	 * @param string $error   Machine code.
	 * @param string $message Human text.
	 * @return array<string, mixed>
	 */
	public function mark_status( $job_id, $status, $error, $message ) {
		return $this->update(
			array(
				'job_id'  => (string) $job_id,
				'status'  => sanitize_key( (string) $status ),
				'error'   => sanitize_key( (string) $error ),
				'message' => sanitize_text_field( (string) $message ),
			)
		);
	}

	/**
	 * Drop a product from stored cloud issues after a merchant-applied suggestion.
	 *
	 * Keeps the dashboard honest until the next cloud scan replaces the payload.
	 * Does not change score/band (those refresh on the next Cloud result).
	 *
	 * @since 0.2.5
	 * @param int    $product_id WooCommerce product ID.
	 * @param string $field      Applied field (name|description).
	 * @return array<string, mixed> Updated job record.
	 */
	public function mark_suggestion_applied( $product_id, $field ) {
		$product_id = (int) $product_id;
		$field      = sanitize_key( (string) $field );

		if ( $product_id <= 0 || ! in_array( $field, array( 'name', 'description' ), true ) ) {
			return $this->get();
		}

		$job    = $this->get();
		$issues = isset( $job['issues'] ) && is_array( $job['issues'] ) ? $job['issues'] : array();
		if ( empty( $issues ) ) {
			return $job;
		}

		$next     = array();
		$findings = 0;

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}

			$updated = $this->remove_applied_product_from_issue( $issue, $product_id, $field );
			if ( null === $updated ) {
				continue;
			}

			$next[]    = $updated;
			$findings += isset( $updated['affected_products'] ) ? (int) $updated['affected_products'] : 0;
		}

		return $this->update(
			array(
				'issues'     => $next,
				'has_issues' => ! empty( $next ),
				'findings'   => $findings,
			)
		);
	}

	/**
	 * Remove one product from a cloud issue when the applied field matches.
	 *
	 * @since 0.2.5
	 * @param array<string, mixed> $issue      Issue row.
	 * @param int                  $product_id Product ID.
	 * @param string               $field      Applied field.
	 * @return array<string, mixed>|null Updated issue, or null when empty.
	 */
	private function remove_applied_product_from_issue( array $issue, $product_id, $field ) {
		if ( ! $this->issue_covers_applied_fix( $issue, $product_id, $field ) ) {
			return $issue;
		}

		$products = array();
		if ( isset( $issue['products'] ) && is_array( $issue['products'] ) ) {
			foreach ( $issue['products'] as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) === (int) $product_id ) {
					continue;
				}
				$products[] = $row;
			}
		}

		$product_ids = array();
		if ( isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ) {
			foreach ( $issue['product_ids'] as $id ) {
				if ( (int) $id === (int) $product_id ) {
					continue;
				}
				$product_ids[] = (int) $id;
			}
		}

		$previous_affected = isset( $issue['affected_products'] ) ? (int) $issue['affected_products'] : 0;
		$listed            = max( count( $products ), count( $product_ids ) );
		$affected          = $previous_affected > $listed
			? max( 0, $previous_affected - 1 )
			: $listed;

		if ( $affected <= 0 && empty( $products ) && empty( $product_ids ) ) {
			return null;
		}

		$issue['products']          = $products;
		$issue['product_ids']       = $product_ids;
		$issue['affected_products'] = $affected;

		if ( isset( $issue['suggestion'] ) && is_array( $issue['suggestion'] ) ) {
			$sug_field = sanitize_key( (string) ( $issue['suggestion']['field'] ?? '' ) );
			if ( $sug_field === $field && count( $product_ids ) <= 1 ) {
				$issue['suggestion'] = array();
			}
		}

		return $issue;
	}

	/**
	 * Whether this issue listed the product for the applied field.
	 *
	 * @since 0.2.5
	 * @param array<string, mixed> $issue      Issue row.
	 * @param int                  $product_id Product ID.
	 * @param string               $field      Applied field.
	 * @return bool
	 */
	private function issue_covers_applied_fix( array $issue, $product_id, $field ) {
		$in_issue = false;
		$ids      = isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] )
			? array_map( 'intval', $issue['product_ids'] )
			: array();

		if ( in_array( (int) $product_id, $ids, true ) ) {
			$in_issue = true;
		}

		$products = isset( $issue['products'] ) && is_array( $issue['products'] ) ? $issue['products'] : array();
		foreach ( $products as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) !== (int) $product_id ) {
				continue;
			}
			$in_issue  = true;
			$sug_field = sanitize_key( (string) ( $row['suggestion']['field'] ?? '' ) );
			if ( $sug_field === $field ) {
				return true;
			}
		}

		if ( ! $in_issue ) {
			return false;
		}

		if ( sanitize_key( (string) ( $issue['field'] ?? '' ) ) === $field ) {
			return true;
		}

		return sanitize_key( (string) ( $issue['suggestion']['field'] ?? '' ) ) === $field;
	}

	/**
	 * Find a stored cloud suggestion for this product/field (and optional id/text).
	 *
	 * On match returns the sanitized stored `after` text. Callers must apply that
	 * value, not the request body's `after`.
	 *
	 * @since 0.2.2
	 * @param int    $product_id    WooCommerce product ID.
	 * @param string $field         Field key.
	 * @param string $after         Suggested value from the request (text match path).
	 * @param string $suggestion_id Optional suggestion id from Cloud.
	 * @return string|false Sanitized stored after, or false when unknown.
	 */
	public function has_matching_suggestion( $product_id, $field, $after, $suggestion_id = '' ) {
		$product_id    = (int) $product_id;
		$field         = sanitize_key( (string) $field );
		$suggestion_id = sanitize_text_field( (string) $suggestion_id );

		if ( $product_id <= 0 || ! in_array( $field, array( 'name', 'description' ), true ) ) {
			return false;
		}

		$want_after = 'description' === $field
			? wp_kses_post( (string) $after )
			: sanitize_text_field( (string) $after );

		if ( '' === $want_after && '' === $suggestion_id ) {
			return false;
		}

		$job    = $this->get();
		$issues = isset( $job['issues'] ) && is_array( $job['issues'] ) ? $job['issues'] : array();

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}

			$matched = $this->suggestion_matches(
				isset( $issue['suggestion'] ) && is_array( $issue['suggestion'] ) ? $issue['suggestion'] : array(),
				$product_id,
				$field,
				$want_after,
				$suggestion_id,
				isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ? $issue['product_ids'] : array()
			);
			if ( false !== $matched ) {
				return $matched;
			}

			$products = isset( $issue['products'] ) && is_array( $issue['products'] ) ? $issue['products'] : array();
			foreach ( $products as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) !== $product_id ) {
					continue;
				}
				$matched = $this->suggestion_matches(
					isset( $row['suggestion'] ) && is_array( $row['suggestion'] ) ? $row['suggestion'] : array(),
					$product_id,
					$field,
					$want_after,
					$suggestion_id,
					array( $product_id )
				);
				if ( false !== $matched ) {
					return $matched;
				}
			}
		}

		return false;
	}

	/**
	 * Compare one suggestion payload to the requested edit.
	 *
	 * A matching suggestion_id still requires $product_id in $product_ids.
	 *
	 * @since 0.2.2
	 * @param array<string, mixed> $suggestion    Stored suggestion.
	 * @param int                  $product_id    Product ID.
	 * @param string               $field         Field.
	 * @param string               $want_after    Sanitized after text from the request.
	 * @param string               $suggestion_id Optional id.
	 * @param array<int, mixed>    $product_ids   Row ID or issue product_ids.
	 * @return string|false Sanitized stored after on match, else false.
	 */
	private function suggestion_matches( array $suggestion, $product_id, $field, $want_after, $suggestion_id, array $product_ids ) {
		if ( empty( $suggestion['after'] ) || empty( $suggestion['field'] ) ) {
			return false;
		}

		$sug_field = sanitize_key( (string) $suggestion['field'] );
		if ( $sug_field !== $field ) {
			return false;
		}

		$ids = array_map( 'intval', $product_ids );
		if ( ! in_array( (int) $product_id, $ids, true ) ) {
			return false;
		}

		$stored_after = 'description' === $field
			? wp_kses_post( (string) $suggestion['after'] )
			: sanitize_text_field( (string) $suggestion['after'] );

		if ( '' !== $suggestion_id ) {
			$stored_id = isset( $suggestion['id'] ) ? sanitize_text_field( (string) $suggestion['id'] ) : '';
			if ( '' !== $stored_id && $stored_id === $suggestion_id ) {
				return $stored_after;
			}
		}

		return $stored_after === $want_after ? $stored_after : false;
	}

	/**
	 * Keep cloud issues inside the existing Issue shape.
	 *
	 * @since 0.2.0
	 * @param array<int, mixed> $raw Raw issues.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_issues( array $raw ) {
		$issues = array();

		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$issue         = Issue::from_array( $item );
			$issue->source = Issue::SOURCE_CLOUD;
			$issues[]      = $issue->to_array();
			if ( count( $issues ) >= self::ISSUE_CAP ) {
				break;
			}
		}

		return $issues;
	}
}
