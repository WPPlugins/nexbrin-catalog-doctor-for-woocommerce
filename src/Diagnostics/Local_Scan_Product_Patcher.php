<?php
/**
 * Patch the last local scan for one WooCommerce product after save/delete.
 *
 * @package CatalogDoctor
 * @since   0.2.6
 */

namespace CatalogDoctor\Diagnostics;

use CatalogDoctor\Diagnostics\Rules\Duplicate_Sku_Rule;
use CatalogDoctor\WooCommerce\Product_Collector;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Class Local_Scan_Product_Patcher
 *
 * @since 0.2.6
 */
final class Local_Scan_Product_Patcher {

	const SAMPLE_CAP = 20;

	const ID_CAP = 100;

	/**
	 * Collector.
	 *
	 * @var Product_Collector
	 */
	private $collector;

	/**
	 * Score engine.
	 *
	 * @var Health_Score_Engine
	 */
	private $score_engine;

	/**
	 * Constructor.
	 *
	 * @param Product_Collector|null   $collector    Collector.
	 * @param Health_Score_Engine|null $score_engine Score engine.
	 */
	public function __construct( $collector = null, $score_engine = null ) {
		$this->collector    = $collector instanceof Product_Collector ? $collector : new Product_Collector();
		$this->score_engine = $score_engine instanceof Health_Score_Engine ? $score_engine : new Health_Score_Engine();
	}

	/**
	 * Re-check one product and update the stored local scan in place.
	 *
	 * No-ops when there is no stored local scan yet. Never contacts Cloud.
	 *
	 * @param int         $product_id WooCommerce product ID.
	 * @param string|null $previous_sku SKU before save (for duplicate_sku groups).
	 * @return array<string, mixed>|null Updated scan array, or null when skipped.
	 */
	public function refresh_product( $product_id, $previous_sku = null ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return null;
		}

		$stored = get_option( Local_Scan_Service::OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored['issues'] ) || ! is_array( $stored['issues'] ) ) {
			return null;
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( ! $product instanceof WC_Product ) {
			$stored = $this->remove_product_from_all_issues( $stored, $product_id );
			return $this->persist( $stored );
		}

		$snapshot = $this->collector->from_product( $product );

		return $this->apply_snapshot(
			$stored,
			$snapshot,
			null !== $previous_sku ? (string) $previous_sku : null
		);
	}

	/**
	 * Apply local rules for one snapshot onto a stored scan array and persist.
	 *
	 * @since 0.2.6
	 * @param array<string, mixed> $stored       Stored scan.
	 * @param Product_Snapshot     $snapshot     Product snapshot.
	 * @param string|null          $previous_sku Previous SKU.
	 * @return array<string, mixed>
	 */
	public function apply_snapshot( array $stored, Product_Snapshot $snapshot, $previous_sku = null ) {
		if ( empty( $stored['issues'] ) || ! is_array( $stored['issues'] ) ) {
			$stored['issues'] = array();
		}

		$rules = Diagnostic_Engine::default_rules();

		foreach ( $rules as $rule ) {
			if ( ! $rule instanceof Diagnostic_Rule_Interface ) {
				continue;
			}

			if ( $rule instanceof Duplicate_Sku_Rule ) {
				continue;
			}

			if ( ! $rule instanceof Abstract_Rule ) {
				continue;
			}

			$fails  = $rule->product_fails( $snapshot );
			$stored = $this->patch_per_product_issue( $stored, $rule, $snapshot, $fails );
		}

		$stored = $this->patch_duplicate_sku_groups(
			$stored,
			$snapshot,
			null !== $previous_sku ? (string) $previous_sku : null
		);

		return $this->persist( $stored );
	}

	/**
	 * Remove a deleted/trashed product from every local issue.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|null
	 */
	public function remove_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return null;
		}

		$stored = get_option( Local_Scan_Service::OPTION_KEY, null );
		if ( ! is_array( $stored ) || empty( $stored['issues'] ) || ! is_array( $stored['issues'] ) ) {
			return null;
		}

		$stored = $this->remove_product_from_all_issues( $stored, $product_id );
		return $this->persist( $stored );
	}

	/**
	 * Patch one Abstract_Rule issue for a single product.
	 *
	 * @param array<string, mixed> $stored   Scan.
	 * @param Abstract_Rule        $rule     Rule.
	 * @param Product_Snapshot     $snapshot Product.
	 * @param bool                 $fails    Whether it fails now.
	 * @return array<string, mixed>
	 */
	private function patch_per_product_issue( array $stored, Abstract_Rule $rule, Product_Snapshot $snapshot, $fails ) {
		$rule_id    = $rule->id();
		$product_id = (int) $snapshot->id;
		$index      = $this->find_issue_index( $stored['issues'], $rule_id );

		if ( $fails ) {
			if ( false === $index ) {
				$issue              = Issue::from_rule( $rule, array( $product_id ), array( $snapshot ) );
				$stored['issues'][] = $issue->to_array();
				return $stored;
			}

			$issue = $stored['issues'][ $index ];
			$ids   = isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ? array_map( 'intval', $issue['product_ids'] ) : array();
			if ( ! in_array( $product_id, $ids, true ) ) {
				$ids[]                      = $product_id;
				$issue['affected_products'] = isset( $issue['affected_products'] )
					? (int) $issue['affected_products'] + 1
					: count( $ids );
			} else {
				$issue['affected_products'] = max( (int) ( $issue['affected_products'] ?? 0 ), count( $ids ) );
			}

			$issue['product_ids']       = array_slice( array_values( array_unique( $ids ) ), 0, self::ID_CAP );
			$issue['products']          = $this->upsert_product_row(
				isset( $issue['products'] ) && is_array( $issue['products'] ) ? $issue['products'] : array(),
				$snapshot
			);
			$stored['issues'][ $index ] = $issue;
			return $stored;
		}

		if ( false === $index ) {
			return $stored;
		}

		$stored['issues'][ $index ] = $this->strip_product_from_issue( $stored['issues'][ $index ], $product_id );
		if ( $this->issue_is_empty( $stored['issues'][ $index ] ) ) {
			array_splice( $stored['issues'], $index, 1 );
		}

		return $stored;
	}

	/**
	 * Refresh duplicate_sku using the product's previous and current SKU groups.
	 *
	 * @param array<string, mixed> $stored       Scan.
	 * @param Product_Snapshot     $snapshot     Saved product.
	 * @param string|null          $previous_sku SKU before save.
	 * @return array<string, mixed>
	 */
	private function patch_duplicate_sku_groups( array $stored, Product_Snapshot $snapshot, $previous_sku ) {
		$skus    = array();
		$current = trim( (string) $snapshot->sku );
		if ( '' !== $current ) {
			$skus[] = $current;
		}
		if ( null !== $previous_sku ) {
			$prev = trim( (string) $previous_sku );
			if ( '' !== $prev && $prev !== $current ) {
				$skus[] = $prev;
			}
		}

		// Always drop this product first, then re-add if its current SKU is duplicated.
		$stored = $this->remove_product_from_rule_issue( $stored, 'duplicate_sku', (int) $snapshot->id );

		foreach ( $skus as $sku ) {
			$ids = $this->published_ids_with_sku( $sku );
			if ( count( $ids ) <= 1 ) {
				foreach ( $ids as $id ) {
					$stored = $this->remove_product_from_rule_issue( $stored, 'duplicate_sku', (int) $id );
				}
				continue;
			}

			$stored = $this->ensure_duplicate_sku_issue( $stored, $ids );
		}

		return $stored;
	}

	/**
	 * Ensure duplicate_sku lists these IDs.
	 *
	 * @param array<string, mixed> $stored Scan.
	 * @param array<int, int>      $ids    Duplicate product IDs.
	 * @return array<string, mixed>
	 */
	private function ensure_duplicate_sku_issue( array $stored, array $ids ) {
		$rule  = new Duplicate_Sku_Rule();
		$index = $this->find_issue_index( $stored['issues'], 'duplicate_sku' );
		$rows  = array();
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

		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );

		if ( false === $index ) {
			$issue                          = Issue::from_rule( $rule, $ids, array() );
			$issue_arr                      = $issue->to_array();
			$issue_arr['products']          = array_slice( $rows, 0, self::SAMPLE_CAP );
			$issue_arr['affected_products'] = count( $ids );
			$stored['issues'][]             = $issue_arr;
			return $stored;
		}

		$issue        = $stored['issues'][ $index ];
		$existing_ids = isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ? array_map( 'intval', $issue['product_ids'] ) : array();
		$merged_ids   = array_values( array_unique( array_merge( $existing_ids, $ids ) ) );
		$added        = count( array_diff( $ids, $existing_ids ) );

		$issue['product_ids']       = array_slice( $merged_ids, 0, self::ID_CAP );
		$issue['affected_products'] = max(
			(int) ( $issue['affected_products'] ?? 0 ) + $added,
			count( $merged_ids )
		);

		$products = isset( $issue['products'] ) && is_array( $issue['products'] ) ? $issue['products'] : array();
		foreach ( $rows as $row ) {
			$products = $this->upsert_product_row_array( $products, $row );
		}
		$issue['products']          = array_slice( $products, 0, self::SAMPLE_CAP );
		$stored['issues'][ $index ] = $issue;

		return $stored;
	}

	/**
	 * Published product IDs sharing a SKU.
	 *
	 * @param string $sku SKU.
	 * @return array<int, int>
	 */
	private function published_ids_with_sku( $sku ) {
		$sku = trim( (string) $sku );
		if ( '' === $sku || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$ids = wc_get_products(
			array(
				'sku'    => $sku,
				'status' => array( 'publish' ),
				'limit'  => 50,
				'return' => 'ids',
				'type'   => array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) ),
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Remove a product from every issue.
	 *
	 * @param array<string, mixed> $stored     Scan.
	 * @param int                  $product_id Product ID.
	 * @return array<string, mixed>
	 */
	private function remove_product_from_all_issues( array $stored, $product_id ) {
		$next = array();
		foreach ( $stored['issues'] as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$issue = $this->strip_product_from_issue( $issue, $product_id );
			if ( $this->issue_is_empty( $issue ) ) {
				continue;
			}
			$next[] = $issue;
		}
		$stored['issues'] = $next;
		return $stored;
	}

	/**
	 * Remove a product from one rule id.
	 *
	 * @param array<string, mixed> $stored     Scan.
	 * @param string               $rule_id    Rule id.
	 * @param int                  $product_id Product ID.
	 * @return array<string, mixed>
	 */
	private function remove_product_from_rule_issue( array $stored, $rule_id, $product_id ) {
		$index = $this->find_issue_index( $stored['issues'], $rule_id );
		if ( false === $index ) {
			return $stored;
		}

		$stored['issues'][ $index ] = $this->strip_product_from_issue( $stored['issues'][ $index ], $product_id );
		if ( $this->issue_is_empty( $stored['issues'][ $index ] ) ) {
			array_splice( $stored['issues'], $index, 1 );
		}

		return $stored;
	}

	/**
	 * Strip one product from an issue array.
	 *
	 * @param array<string, mixed> $issue      Issue.
	 * @param int                  $product_id Product ID.
	 * @return array<string, mixed>
	 */
	private function strip_product_from_issue( array $issue, $product_id ) {
		$product_id = (int) $product_id;
		$had        = false;

		$ids = array();
		if ( isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ) {
			foreach ( $issue['product_ids'] as $id ) {
				if ( (int) $id === $product_id ) {
					$had = true;
					continue;
				}
				$ids[] = (int) $id;
			}
		}

		$products = array();
		if ( isset( $issue['products'] ) && is_array( $issue['products'] ) ) {
			foreach ( $issue['products'] as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) === $product_id ) {
					if ( is_array( $row ) && (int) ( $row['id'] ?? 0 ) === $product_id ) {
						$had = true;
					}
					continue;
				}
				$products[] = $row;
			}
		}

		$issue['product_ids'] = $ids;
		$issue['products']    = $products;
		if ( $had ) {
			$previous                   = isset( $issue['affected_products'] ) ? (int) $issue['affected_products'] : 0;
			$listed                     = max( count( $ids ), count( $products ) );
			$issue['affected_products'] = $previous > $listed ? max( 0, $previous - 1 ) : $listed;
		}

		return $issue;
	}

	/**
	 * Whether an issue has no remaining affected products.
	 *
	 * @param array<string, mixed> $issue Issue.
	 * @return bool
	 */
	private function issue_is_empty( array $issue ) {
		$affected = isset( $issue['affected_products'] ) ? (int) $issue['affected_products'] : 0;
		$ids      = isset( $issue['product_ids'] ) && is_array( $issue['product_ids'] ) ? $issue['product_ids'] : array();
		$products = isset( $issue['products'] ) && is_array( $issue['products'] ) ? $issue['products'] : array();

		return $affected <= 0 && empty( $ids ) && empty( $products );
	}

	/**
	 * Find an issue row by rule id/code.
	 *
	 * @param array<int, mixed> $issues  Issues.
	 * @param string            $rule_id Rule id.
	 * @return int|false
	 */
	private function find_issue_index( array $issues, $rule_id ) {
		foreach ( $issues as $index => $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$id = isset( $issue['id'] ) ? (string) $issue['id'] : '';
			if ( '' === $id && isset( $issue['code'] ) ) {
				$id = (string) $issue['code'];
			}
			if ( $id === $rule_id ) {
				return (int) $index;
			}
		}

		return false;
	}

	/**
	 * Insert or update a sample product row from a snapshot.
	 *
	 * @param array<int, mixed> $products Products rows.
	 * @param Product_Snapshot  $snapshot Snapshot.
	 * @return array<int, array<string, mixed>>
	 */
	private function upsert_product_row( array $products, Product_Snapshot $snapshot ) {
		return $this->upsert_product_row_array(
			$products,
			array(
				'id'   => (int) $snapshot->id,
				'name' => (string) $snapshot->name,
				'sku'  => (string) $snapshot->sku,
			)
		);
	}

	/**
	 * Insert or update a sample product row array.
	 *
	 * @param array<int, mixed>    $products Rows.
	 * @param array<string, mixed> $row      Row.
	 * @return array<int, array<string, mixed>>
	 */
	private function upsert_product_row_array( array $products, array $row ) {
		$id   = (int) ( $row['id'] ?? 0 );
		$next = array();
		$seen = false;

		foreach ( $products as $existing ) {
			if ( ! is_array( $existing ) ) {
				continue;
			}
			if ( (int) ( $existing['id'] ?? 0 ) === $id ) {
				$next[] = array_merge( $existing, $row );
				$seen   = true;
				continue;
			}
			$next[] = $existing;
		}

		if ( ! $seen && $id > 0 ) {
			$next[] = $row;
		}

		return array_slice( $next, 0, self::SAMPLE_CAP );
	}

	/**
	 * Recalculate score counters and save.
	 *
	 * @param array<string, mixed> $stored Scan.
	 * @return array<string, mixed>
	 */
	private function persist( array $stored ) {
		$issue_objects = array();
		$critical      = 0;
		$warnings      = 0;
		$opportunities = 0;

		foreach ( $stored['issues'] as $issue ) {
			if ( ! is_array( $issue ) ) {
				continue;
			}
			$obj             = Issue::from_array( $issue );
			$obj->source     = Issue::SOURCE_LOCAL;
			$issue_objects[] = $obj;

			if ( Issue::SEVERITY_CRITICAL === $obj->severity ) {
				++$critical;
			} elseif ( in_array( $obj->severity, array( Issue::SEVERITY_HIGH, Issue::SEVERITY_MEDIUM ), true ) ) {
				++$warnings;
			} else {
				++$opportunities;
			}
		}

		$count  = isset( $stored['products_scanned'] ) ? (int) $stored['products_scanned'] : count( $issue_objects );
		$health = $this->score_engine->calculate( $issue_objects, $count > 0 ? $count : 1 );

		$stored['issues']          = array_map(
			static function ( Issue $issue ) {
				return $issue->to_array();
			},
			$issue_objects
		);
		$stored['score']           = $health->score;
		$stored['band']            = $health->band;
		$stored['critical_issues'] = $critical;
		$stored['warnings']        = $warnings;
		$stored['opportunities']   = $opportunities;
		$stored['updated_at']      = gmdate( 'c' );

		update_option( Local_Scan_Service::OPTION_KEY, $stored, false );

		return $stored;
	}
}
