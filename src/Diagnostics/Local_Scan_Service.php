<?php
/**
 * Run and persist a local catalog scan.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

use CatalogDoctor\WooCommerce\Product_Collector;

defined( 'ABSPATH' ) || exit;

/**
 * Class Local_Scan_Service
 */
final class Local_Scan_Service {

	const OPTION_KEY = 'catalog_doctor_last_local_scan';

	/**
	 * Collector.
	 *
	 * @var Product_Collector
	 */
	private $collector;

	/**
	 * Engine.
	 *
	 * @var Diagnostic_Engine
	 */
	private $engine;

	/**
	 * Constructor.
	 *
	 * @param Product_Collector|null $collector Collector.
	 * @param Diagnostic_Engine|null $engine    Engine.
	 */
	public function __construct( $collector = null, $engine = null ) {
		$this->collector = $collector instanceof Product_Collector ? $collector : new Product_Collector();
		$this->engine    = $engine instanceof Diagnostic_Engine ? $engine : new Diagnostic_Engine( Diagnostic_Engine::default_rules() );
	}

	/**
	 * Run a local scan. Never contacts Catalog Doctor Cloud.
	 *
	 * Pages the catalog and evaluates each batch so large stores do not keep
	 * every product snapshot in memory at once.
	 *
	 * @return Scan_Result
	 */
	public function run() {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}

		$collector = $this->collector;
		$result    = $this->engine->scan_batches(
			static function ( $callback ) use ( $collector ) {
				$collector->each_batch( $callback );
			}
		);
		update_option( self::OPTION_KEY, $result->to_array(), false );

		return $result;
	}

	/**
	 * Last stored local scan.
	 *
	 * @return array<string, mixed>|null
	 */
	public function last() {
		$stored = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $stored ) ) {
			return null;
		}

		return $this->ensure_product_samples( $stored );
	}

	/**
	 * Fill product name/SKU samples when an older stored scan only has IDs.
	 *
	 * @param array<string, mixed> $scan Stored scan.
	 * @return array<string, mixed>
	 */
	private function ensure_product_samples( array $scan ) {
		if ( empty( $scan['issues'] ) || ! is_array( $scan['issues'] ) ) {
			return $scan;
		}

		foreach ( $scan['issues'] as $index => $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}

			if ( ! empty( $issue['products'] ) && is_array( $issue['products'] ) ) {
				$has_name = false;
				foreach ( $issue['products'] as $row ) {
					if ( is_array( $row ) && ! empty( $row['name'] ) ) {
						$has_name = true;
						break;
					}
				}
				if ( $has_name ) {
					continue;
				}
			}

			$ids                                  = isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ? array_map( 'intval', $issue['product_ids'] ) : array();
			$scan['issues'][ $index ]['products'] = $this->lookup_product_rows( $ids );
		}

		return $scan;
	}

	/**
	 * Resolve sample product titles from WooCommerce.
	 *
	 * @param array<int, int> $ids Product IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private function lookup_product_rows( array $ids ) {
		$rows = array();

		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}

			$rows[] = array(
				'id'   => $id,
				'name' => (string) get_the_title( $id ),
				'sku'  => (string) get_post_meta( $id, '_sku', true ),
			);
		}

		return $rows;
	}

	/**
	 * Normalized products for an optional later cloud sync.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function normalized_catalog() {
		$out = array();
		$this->collector->each_batch(
			static function ( array $snapshots ) use ( &$out ) {
				foreach ( $snapshots as $snapshot ) {
					$out[] = $snapshot->to_sync_array();
				}
				return true;
			}
		);
		return $out;
	}
}
