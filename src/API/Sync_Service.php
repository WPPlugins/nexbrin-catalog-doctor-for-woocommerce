<?php
/**
 * Optional cloud sync after consent. Conservative V1: payload builder + gated send.
 *
 * SaaS must treat POST /api/v1/products/sync chunks as: replace on chunk_index 0,
 * append later chunks, and only finalize when chunk_last is true.
 *
 * Mid-push progress is saved per cloud job_id so an expired collect can resume
 * the same SaaS job at the next chunk_index.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\API;

use CatalogDoctor\Auth\Auth_Interface;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\Settings\Settings_Repository;
use CatalogDoctor\WooCommerce\Product_Collector;

defined( 'ABSPATH' ) || exit;

/**
 * Class Sync_Service
 */
final class Sync_Service {

	const PROGRESS_OPTION = 'catalog_doctor_sync_progress';

	/**
	 * Auth.
	 *
	 * @var Auth_Interface
	 */
	private $auth;

	/**
	 * Client.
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
	 * Active cloud job id for progress tracking.
	 *
	 * @var string
	 */
	private $job_id = '';

	/**
	 * Constructor.
	 *
	 * @param Auth_Interface           $auth     Auth.
	 * @param Client_Interface         $client   Client.
	 * @param Settings_Repository|null $settings Settings.
	 */
	public function __construct( Auth_Interface $auth, Client_Interface $client, $settings = null ) {
		$this->auth     = $auth;
		$this->client   = $client;
		$this->settings = $settings instanceof Settings_Repository ? $settings : new Settings_Repository();
	}

	/**
	 * Sync catalog if connected. Never sends PII.
	 *
	 * @param bool   $resume Continue from the last saved after_id when possible.
	 * @param string $job_id Cloud job id for resume tracking.
	 * @return array<string, mixed>
	 */
	public function sync( $resume = true, $job_id = '' ) {
		if ( ! Consent::allows_outbound() ) {
			return Consent::denied_response();
		}

		if ( ! $this->auth->is_connected() ) {
			return array(
				'ok'      => false,
				'error'   => 'not_connected',
				'message' => __( 'Connect Catalog Doctor before syncing catalog data.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}

		$this->job_id   = (string) $job_id;
		$token          = $this->auth->get_store_token();
		$chunk          = (int) apply_filters( 'catalog_doctor_sync_chunk_size', 200 );
		$chunk          = $chunk < 1 ? 200 : min( 500, $chunk );
		$pending        = array();
		$pending_max_id = 0;
		$progress       = $this->progress_for_job( $resume, $this->job_id );
		$index          = (int) $progress['chunk_index'];
		$after_id       = (int) $progress['after_id'];
		$sent           = (int) $progress['sent'];
		$failed         = null;
		$include_drafts = $this->settings->sync_drafts_private();
		$collector      = new Product_Collector();

		$collector->each_batch_from(
			$after_id,
			function ( array $snapshots ) use ( &$pending, &$pending_max_id, &$index, &$sent, &$failed, &$after_id, $chunk, $token, $include_drafts ) {
				foreach ( $snapshots as $snapshot ) {
					if ( ! $include_drafts && 'publish' !== $snapshot->status ) {
						continue;
					}

					$pending[]      = $snapshot->to_sync_array();
					$pending_max_id = max( $pending_max_id, (int) $snapshot->id );

					if ( count( $pending ) >= $chunk ) {
						$result = $this->send_chunk( $token, $pending, $index, false );
						if ( empty( $result['ok'] ) ) {
							$failed = $result;
							$this->save_progress( $after_id, $index, $sent );
							return false;
						}
						$sent          += count( $pending );
						$after_id       = max( $after_id, $pending_max_id );
						$pending        = array();
						$pending_max_id = 0;
						++$index;
						$this->save_progress( $after_id, $index, $sent );
					}
				}

				return true;
			}
		);

		if ( is_array( $failed ) ) {
			$failed['products_count'] = $sent;
			return $failed;
		}

		$result = $this->send_chunk( $token, $pending, $index, true );
		if ( ! is_array( $result ) ) {
			$this->save_progress( $after_id, $index, $sent );
			return array(
				'ok'             => false,
				'error'          => 'api_error',
				'message'        => __( 'Catalog sync failed.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				'products_count' => $sent,
			);
		}

		if ( empty( $result['ok'] ) ) {
			$this->save_progress( $after_id, $index, $sent );
			$result['products_count'] = $sent;
			return $result;
		}

		$this->clear_progress();
		$result['products_count'] = $sent + count( $pending );

		return $result;
	}

	/**
	 * Whether saved progress belongs to this cloud job.
	 *
	 * @since 0.2.1
	 * @param string $job_id Job id.
	 * @return bool
	 */
	public static function has_progress_for( $job_id ) {
		$job_id = (string) $job_id;
		if ( '' === $job_id ) {
			return false;
		}

		$stored = get_option( self::PROGRESS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return false;
		}

		if ( strtolower( (string) ( $stored['job_id'] ?? '' ) ) !== strtolower( $job_id ) ) {
			return false;
		}

		return (int) ( $stored['chunk_index'] ?? 0 ) > 0 || (int) ( $stored['after_id'] ?? 0 ) > 0 || (int) ( $stored['sent'] ?? 0 ) > 0;
	}

	/**
	 * Clear progress unless it belongs to this job (resume after expire).
	 *
	 * @since 0.2.1
	 * @param string $job_id Job id being started.
	 * @return void
	 */
	public static function clear_progress_unless_job( $job_id ) {
		$job_id = (string) $job_id;
		$stored = get_option( self::PROGRESS_OPTION, array() );

		if ( is_array( $stored ) && '' !== $job_id
			&& strtolower( (string) ( $stored['job_id'] ?? '' ) ) === strtolower( $job_id ) ) {
			return;
		}

		delete_option( self::PROGRESS_OPTION );
	}

	/**
	 * Send one catalog page. The last chunk may be empty when the store has no products.
	 *
	 * @since 0.2.1
	 * @param string                           $token    Store token.
	 * @param array<int, array<string, mixed>> $products Products in this chunk.
	 * @param int                              $index    Zero-based chunk index.
	 * @param bool                             $last     Whether this is the final chunk.
	 * @return array<string, mixed>
	 */
	private function send_chunk( $token, array $products, $index, $last ) {
		$result = $this->client->sync_products(
			$token,
			array(
				'store_url'   => home_url( '/' ),
				'products'    => $products,
				'chunk_index' => (int) $index,
				'chunk_last'  => (bool) $last,
			)
		);

		return is_array( $result ) ? $result : array(
			'ok'      => false,
			'error'   => 'api_error',
			'message' => __( 'Catalog sync failed.', 'nexbrin-catalog-doctor-for-woocommerce' ),
		);
	}

	/**
	 * Progress for this job, or empty when resume is off / job mismatch.
	 *
	 * @since 0.2.1
	 * @param bool   $resume Resume flag.
	 * @param string $job_id Job id.
	 * @return array<string, mixed>
	 */
	private function progress_for_job( $resume, $job_id ) {
		if ( ! $resume ) {
			return self::progress_defaults();
		}

		$stored = get_option( self::PROGRESS_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return self::progress_defaults();
		}

		$stored = wp_parse_args( $stored, self::progress_defaults() );
		if ( '' !== $job_id && strtolower( (string) $stored['job_id'] ) !== strtolower( $job_id ) ) {
			return self::progress_defaults();
		}

		return $stored;
	}

	/**
	 * Empty progress.
	 *
	 * @since 0.2.1
	 * @return array<string, mixed>
	 */
	private static function progress_defaults() {
		return array(
			'job_id'      => '',
			'after_id'    => 0,
			'chunk_index' => 0,
			'sent'        => 0,
		);
	}

	/**
	 * Persist resume cursor.
	 *
	 * @since 0.2.1
	 * @param int $after_id Last product id.
	 * @param int $index    Next chunk index.
	 * @param int $sent     Products sent.
	 * @return void
	 */
	private function save_progress( $after_id, $index, $sent ) {
		update_option(
			self::PROGRESS_OPTION,
			array(
				'job_id'      => (string) $this->job_id,
				'after_id'    => (int) $after_id,
				'chunk_index' => (int) $index,
				'sent'        => (int) $sent,
			),
			false
		);
	}

	/**
	 * Clear resume cursor after a successful sync.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	private function clear_progress() {
		delete_option( self::PROGRESS_OPTION );
	}
}
