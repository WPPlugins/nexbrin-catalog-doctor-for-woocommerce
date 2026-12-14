<?php
/**
 * Build Product_Snapshot objects from WooCommerce products.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\WooCommerce;

use CatalogDoctor\Diagnostics\Product_Snapshot;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

defined( 'ABSPATH' ) || exit;

/**
 * Class Product_Collector
 */
final class Product_Collector {

	/**
	 * Collect snapshots. Pages by product ID so a batch-size filter loops instead of truncating.
	 *
	 * @param int $limit  Max products (0 = all).
	 * @param int $offset Ignored. Paging is by ID.
	 * @return array<int, Product_Snapshot>
	 */
	public function collect( $limit = 0, $offset = 0 ) {
		unset( $offset );

		$snapshots = array();
		$cap       = (int) $limit;

		$this->each_batch(
			static function ( array $batch ) use ( &$snapshots, $cap ) {
				foreach ( $batch as $snapshot ) {
					$snapshots[] = $snapshot;
					if ( $cap > 0 && count( $snapshots ) >= $cap ) {
						return false;
					}
				}

				return true;
			}
		);

		return $snapshots;
	}

	/**
	 * Walk the catalog in ID order. The callback returns false to stop.
	 *
	 * @since 0.2.1
	 * @param callable $callback Receives an array of Product_Snapshot.
	 * @return void
	 */
	public function each_batch( $callback ) {
		$this->each_batch_from( 0, $callback );
	}

	/**
	 * Walk the catalog starting after a product ID (sync resume).
	 *
	 * @since 0.2.1
	 * @param int      $after_id Last product ID already processed.
	 * @param callable $callback Receives an array of Product_Snapshot.
	 * @return void
	 */
	public function each_batch_from( $after_id, $callback ) {
		$batch      = self::batch_size();
		$after_id   = (int) $after_id;
		$page_count = 0;

		do {
			$ids = $this->ids_after( $after_id, $batch );
			if ( empty( $ids ) ) {
				break;
			}

			$page_count = count( $ids );
			$snapshots  = $this->snapshots_for_ids( $ids );
			$continue   = $callback( $snapshots );
			$this->release_batch( $ids, $snapshots );
			$after_id = (int) end( $ids );
		} while ( false !== $continue && $page_count === $batch );
	}

	/**
	 * Page size for catalog reads. This is not a maximum catalog size.
	 *
	 * @since 0.2.1
	 * @return int
	 */
	public static function batch_size() {
		/**
		 * Products loaded per page. The scan and sync keep going until the catalog ends.
		 *
		 * @since 0.2.1
		 * @param int $batch_size Batch size.
		 */
		$size = (int) apply_filters( 'catalog_doctor_scan_batch_size', 200 );

		if ( $size < 1 ) {
			$size = 200;
		}

		return min( 500, $size );
	}

	/**
	 * Statuses included in a scan. Published products are the feed catalog. Drafts, pending, and private stay informational.
	 *
	 * @since 0.2.1
	 * @return array<int, string>
	 */
	public static function statuses() {
		/**
		 * Post statuses included in a local scan.
		 *
		 * @since 0.2.1
		 * @param array<int, string> $statuses Statuses.
		 */
		$statuses = apply_filters( 'catalog_doctor_product_statuses', array( 'publish', 'draft', 'pending', 'private' ) );

		if ( ! is_array( $statuses ) || empty( $statuses ) ) {
			return array( 'publish' );
		}

		$allowed = array( 'publish', 'draft', 'pending', 'private' );
		$clean   = array();

		foreach ( $statuses as $status ) {
			$status = sanitize_key( (string) $status );
			if ( in_array( $status, $allowed, true ) ) {
				$clean[] = $status;
			}
		}

		return empty( $clean ) ? array( 'publish' ) : array_values( array_unique( $clean ) );
	}

	/**
	 * Next page of product IDs.
	 *
	 * @since 0.2.1
	 * @param int $after_id Last ID already read.
	 * @param int $limit    Page size.
	 * @return array<int, int>
	 */
	private function ids_after( $after_id, $limit ) {
		global $wpdb;

		if ( ! isset( $wpdb->posts ) ) {
			return array();
		}

		$after_id = (int) $after_id;
		$limit    = (int) $limit;
		$statuses = self::statuses();

		$holders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic IN list; placeholders match $statuses.
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ($holders) AND ID > %d ORDER BY ID ASC LIMIT %d";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql placeholders built above for the status list.
		$prepared = $wpdb->prepare( $sql, array_merge( $statuses, array( $after_id, $limit ) ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ID pages must reflect live catalog during scan/sync; not cached.
		$ids = $wpdb->get_col( $prepared );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Snapshots for one ID page, in ID order.
	 *
	 * @since 0.2.1
	 * @param array<int, int> $ids Product IDs.
	 * @return array<int, Product_Snapshot>
	 */
	private function snapshots_for_ids( array $ids ) {
		if ( empty( $ids ) || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$args = array(
			'include' => $ids,
			'limit'   => count( $ids ),
			'status'  => self::statuses(),
			'type'    => array( 'simple', 'variable', 'external', 'grouped' ),
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'objects',
		);

		/**
		 * Filter WooCommerce query args for a local scan page.
		 *
		 * @param array<string, mixed> $args Query args.
		 */
		$args     = apply_filters( 'catalog_doctor_product_query_args', $args );
		$products = wc_get_products( $args );
		$by_id    = array();

		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product ) {
				$snapshot                     = $this->from_product( $product );
				$by_id[ (int) $snapshot->id ] = $snapshot;
			}
		}

		$ordered = array();
		foreach ( $ids as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$ordered[] = $by_id[ $id ];
			}
		}

		return $ordered;
	}

	/**
	 * Drop WooCommerce objects for this page before the next one.
	 *
	 * @since 0.2.1
	 * @param array<int, int>              $ids       Product IDs.
	 * @param array<int, Product_Snapshot> $snapshots Snapshots.
	 * @return void
	 */
	private function release_batch( array $ids, array $snapshots ) {
		foreach ( $snapshots as $snapshot ) {
			if ( $snapshot instanceof Product_Snapshot ) {
				foreach ( $snapshot->variations as $variation ) {
					if ( isset( $variation['id'] ) ) {
						$ids[] = (int) $variation['id'];
					}
				}
			}
		}

		foreach ( array_unique( $ids ) as $id ) {
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( (int) $id );
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( (int) $id );
			}
		}
	}

	/**
	 * Normalize a WC product for diagnostics and sync.
	 *
	 * @param WC_Product $product Product.
	 * @return Product_Snapshot
	 */
	public function from_product( WC_Product $product ) {
		$snapshot                     = new Product_Snapshot();
		$snapshot->id                 = (int) $product->get_id();
		$snapshot->name               = (string) $product->get_name();
		$snapshot->description        = (string) $product->get_description();
		$snapshot->short_description  = (string) $product->get_short_description();
		$snapshot->type               = (string) $product->get_type();
		$snapshot->status             = (string) $product->get_status();
		$snapshot->catalog_visibility = (string) $product->get_catalog_visibility();
		$snapshot->sku                = (string) $product->get_sku();
		$snapshot->price              = (string) $product->get_price();
		$snapshot->regular_price      = (string) $product->get_regular_price();
		$snapshot->sale_price         = (string) $product->get_sale_price();
		$snapshot->currency           = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
		$snapshot->permalink          = (string) $product->get_permalink();
		$snapshot->stock_status       = (string) $product->get_stock_status();
		$snapshot->manage_stock       = (bool) $product->get_manage_stock();
		$qty                          = $product->get_stock_quantity();
		$snapshot->stock_quantity     = null === $qty ? null : (int) $qty;
		$snapshot->date_modified      = (string) $product->get_date_modified();
		$image_id                     = (int) $product->get_image_id();
		$image_url                    = $image_id ? (string) wp_get_attachment_url( $image_id ) : '';
		$snapshot->image_url          = $image_url;
		// Featured image must resolve to a real URL; placeholder media is treated as missing by diagnostics.
		$snapshot->has_image  = $image_id > 0 && '' !== $image_url;
		$snapshot->categories = $this->category_names( $product );
		$snapshot->attributes = $this->attribute_payload( $product );
		$snapshot->gtin       = $this->read_gtin( $product );
		$snapshot->brand      = $this->read_brand( $product );

		if ( $product instanceof WC_Product_Variable ) {
			$snapshot->variations = $this->variation_payload( $product );
		}

		return $snapshot;
	}

	/**
	 * Category names.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, string>
	 */
	private function category_names( WC_Product $product ) {
		$names = array();
		foreach ( $product->get_category_ids() as $term_id ) {
			$term = get_term( (int) $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = (string) $term->name;
			}
		}
		return $names;
	}

	/**
	 * Attribute payload (no PII).
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, array<string, mixed>>
	 */
	private function attribute_payload( WC_Product $product ) {
		$out = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( is_object( $attribute ) && method_exists( $attribute, 'get_name' ) ) {
				$name = (string) $attribute->get_name();
				$slug = $name;
				if ( method_exists( $attribute, 'get_id' ) && (int) $attribute->get_id() === 0 ) {
					$slug = sanitize_title( $name );
				}
				$out[] = array(
					'name'      => $name,
					'slug'      => $slug,
					'options'   => method_exists( $attribute, 'get_options' ) ? $attribute->get_options() : array(),
					'variation' => method_exists( $attribute, 'get_variation' ) ? (bool) $attribute->get_variation() : false,
				);
			}
		}
		return $out;
	}

	/**
	 * Variation payload.
	 *
	 * @param WC_Product_Variable $product Variable product.
	 * @return array<int, array<string, mixed>>
	 */
	private function variation_payload( WC_Product_Variable $product ) {
		$out = array();
		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}
			$image_id  = (int) $variation->get_image_id();
			$image_url = $image_id ? (string) wp_get_attachment_url( $image_id ) : '';
			$out[]     = array(
				'id'             => (int) $variation->get_id(),
				'sku'            => (string) $variation->get_sku(),
				'status'         => (string) $variation->get_status(),
				'enabled'        => 'publish' === (string) $variation->get_status(),
				'price'          => (string) $variation->get_price(),
				'regular_price'  => (string) $variation->get_regular_price(),
				'sale_price'     => (string) $variation->get_sale_price(),
				'stock_status'   => (string) $variation->get_stock_status(),
				'manage_stock'   => (bool) $variation->get_manage_stock(),
				'stock_quantity' => $variation->get_stock_quantity(),
				'image_url'      => $image_url,
				'has_image'      => $image_id > 0 && '' !== $image_url,
				'attributes'     => $variation->get_attributes(),
				'permalink'      => (string) $variation->get_permalink(),
				'gtin'           => $this->read_gtin( $variation ),
			);
		}
		return $out;
	}

	/**
	 * GTIN from WooCommerce core or common meta keys.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function read_gtin( WC_Product $product ) {
		if ( method_exists( $product, 'get_global_unique_id' ) ) {
			$value = (string) $product->get_global_unique_id();
			if ( '' !== $value ) {
				return $value;
			}
		}

		$keys = array(
			'_gtin',
			'_upc',
			'_ean',
			'gtin',
			'hwp_product_gtin',
			'_alg_ean',
		);

		foreach ( $keys as $key ) {
			$value = (string) $product->get_meta( $key, true );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Brand from attribute, taxonomy, or meta.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function read_brand( WC_Product $product ) {
		$attr = $product->get_attribute( 'pa_brand' );
		if ( is_string( $attr ) && '' !== $attr ) {
			return $attr;
		}

		$attr = $product->get_attribute( 'brand' );
		if ( is_string( $attr ) && '' !== $attr ) {
			return $attr;
		}

		foreach ( array( 'product_brand', 'pwb-brand' ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $product->get_id(), $taxonomy );
			if ( is_array( $terms ) && isset( $terms[0]->name ) ) {
				return (string) $terms[0]->name;
			}
		}

		foreach ( array( '_brand', 'brand' ) as $key ) {
			$value = (string) $product->get_meta( $key, true );
			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}
}
