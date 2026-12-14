<?php
/**
 * Defense-in-depth limit for SaaS wake calls. Retries of the same job do not count again.
 *
 * @package CatalogDoctor
 * @since   0.2.0
 */

namespace CatalogDoctor\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Inbound_Rate_Limit
 *
 * @since 0.2.0
 */
final class Inbound_Rate_Limit {

	const OPTION_KEY = 'catalog_doctor_cloud_collect_hits';

	const LIMIT = 30;

	const WINDOW = 3600;

	/**
	 * Whether this collect may proceed.
	 *
	 * @since 0.2.0
	 * @param string $job_id Job id.
	 * @return bool
	 */
	public function allow( $job_id ) {
		$job_id = (string) $job_id;
		$hits   = $this->recent();

		if ( '' !== $job_id ) {
			foreach ( $hits as $hit ) {
				if ( isset( $hit['job_id'] ) && (string) $hit['job_id'] === $job_id ) {
					return true;
				}
			}
		}

		if ( count( $hits ) >= self::LIMIT ) {
			return false;
		}

		$hits[] = array(
			'job_id' => $job_id,
			'time'   => time(),
		);
		update_option( self::OPTION_KEY, $hits, false );

		return true;
	}

	/**
	 * Clear hit history.
	 *
	 * @since 0.2.0
	 * @return void
	 */
	public function clear() {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Hits inside the current window.
	 *
	 * @since 0.2.0
	 * @return array<int, array<string, mixed>>
	 */
	private function recent() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$cutoff = time() - self::WINDOW;
		$hits   = array();

		foreach ( $stored as $hit ) {
			if ( ! is_array( $hit ) || empty( $hit['job_id'] ) || ! isset( $hit['time'] ) ) {
				continue;
			}
			if ( (int) $hit['time'] < $cutoff ) {
				continue;
			}
			$hits[] = array(
				'job_id' => (string) $hit['job_id'],
				'time'   => (int) $hit['time'],
			);
		}

		return $hits;
	}
}
