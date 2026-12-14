<?php
/**
 * Duplicate SKUs across the catalog.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Diagnostic_Rule_Interface;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Duplicate_Sku_Rule
 */
final class Duplicate_Sku_Rule implements Diagnostic_Rule_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'duplicate_sku';
	}

	/**
	 * {@inheritdoc}
	 */
	public function severity() {
		return Issue::SEVERITY_HIGH;
	}

	/**
	 * {@inheritdoc}
	 */
	public function title() {
		return __( 'Duplicate SKUs', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'The same SKU is used on more than one product, which breaks unique identifiers in feeds.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'sku';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Give each product a unique SKU.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Evaluate the catalog snapshot list.
	 *
	 * @param array<int, \CatalogDoctor\Diagnostics\Product_Snapshot> $products Products.
	 * @return \CatalogDoctor\Diagnostics\Issue|null
	 */
	public function evaluate( array $products ) {
		$by_sku = array();
		$owners = array();
		$this->accumulate( $products, $by_sku, $owners );

		return $this->finish( $by_sku, $owners );
	}

	/**
	 * Index SKUs from one page for a streaming scan.
	 *
	 * Owners store only id/name/sku so large catalogs do not retain full snapshots.
	 *
	 * @since 0.2.1
	 * @param array<int, Product_Snapshot>                     $products Products.
	 * @param array<string, array<int, int>>                   $by_sku   SKU map.
	 * @param array<int, array{id:int,name:string,sku:string}> $owners Owner samples.
	 * @return void
	 */
	public function accumulate( array $products, array &$by_sku, array &$owners ) {
		foreach ( $products as $product ) {
			if ( ! $product instanceof Product_Snapshot || 'publish' !== $product->status ) {
				continue;
			}

			$this->index_sku(
				$by_sku,
				$owners,
				trim( $product->sku ),
				(int) $product->id,
				(string) $product->name,
				trim( $product->sku )
			);

			foreach ( $product->variations as $variation ) {
				if ( ! is_array( $variation ) || ( isset( $variation['enabled'] ) && empty( $variation['enabled'] ) ) ) {
					continue;
				}

				$variation_id = isset( $variation['id'] ) ? (int) $variation['id'] : 0;
				$sku          = isset( $variation['sku'] ) ? trim( (string) $variation['sku'] ) : '';
				$name         = '' !== $sku ? (string) $product->name : (string) $product->name;
				$this->index_sku(
					$by_sku,
					$owners,
					$sku,
					$variation_id > 0 ? $variation_id : (int) $product->id,
					$name,
					$sku
				);
			}
		}
	}

	/**
	 * Build the duplicate-SKU issue from accumulated maps.
	 *
	 * @since 0.2.1
	 * @param array<string, array<int, int>>                   $by_sku SKU map.
	 * @param array<int, array{id:int,name:string,sku:string}> $owners Owners.
	 * @return Issue|null
	 */
	public function finish( array $by_sku, array $owners ) {
		$ids     = array();
		$samples = array();

		foreach ( $by_sku as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}

			foreach ( $group as $id ) {
				if ( isset( $ids[ $id ] ) ) {
					continue;
				}

				$ids[ $id ] = $id;
				if ( isset( $owners[ $id ] ) && count( $samples ) < 20 ) {
					$samples[] = $owners[ $id ];
				}
			}
		}

		$ids = array_values( $ids );

		if ( empty( $ids ) ) {
			return null;
		}

		$issue                    = new Issue();
		$issue->id                = $this->id();
		$issue->code              = $this->id();
		$issue->severity          = $this->severity();
		$issue->title             = $this->title();
		$issue->description       = $this->description();
		$issue->field             = $this->field();
		$issue->recommendation    = $this->recommendation();
		$issue->source            = Issue::SOURCE_LOCAL;
		$issue->fixable           = false;
		$issue->affected_products = count( $ids );
		$issue->product_ids       = array_slice( array_map( 'intval', $ids ), 0, 100 );
		$issue->products          = $samples;

		return $issue;
	}

	/**
	 * Record one SKU owner in the hash maps.
	 *
	 * @since 0.2.1
	 * @param array<string, array<int, int>>                   $by_sku SKU to owner IDs.
	 * @param array<int, array{id:int,name:string,sku:string}> $owners Owner samples.
	 * @param string                                           $sku    SKU.
	 * @param int                                              $id     Product or variation ID.
	 * @param string                                           $name   Display name.
	 * @param string                                           $row_sku Sample SKU.
	 * @return void
	 */
	private function index_sku( array &$by_sku, array &$owners, $sku, $id, $name, $row_sku ) {
		if ( '' === $sku || $id <= 0 ) {
			return;
		}

		$key = strtolower( $sku );

		if ( ! isset( $by_sku[ $key ] ) ) {
			$by_sku[ $key ] = array();
		}

		$by_sku[ $key ][ $id ] = $id;
		$owners[ $id ]         = array(
			'id'   => (int) $id,
			'name' => (string) $name,
			'sku'  => (string) $row_sku,
		);
	}
}
