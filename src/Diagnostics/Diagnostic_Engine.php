<?php
/**
 * Runs registered local diagnostic rules. Read-only.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Diagnostic_Engine
 */
final class Diagnostic_Engine {

	/**
	 * Rules.
	 *
	 * @var array<int, Diagnostic_Rule_Interface>
	 */
	private $rules;

	/**
	 * Score engine.
	 *
	 * @var Health_Score_Engine
	 */
	private $score_engine;

	/**
	 * Constructor.
	 *
	 * @param array<int, Diagnostic_Rule_Interface> $rules        Rules.
	 * @param Health_Score_Engine|null              $score_engine Score engine.
	 */
	public function __construct( array $rules, $score_engine = null ) {
		$this->rules        = $rules;
		$this->score_engine = $score_engine instanceof Health_Score_Engine ? $score_engine : new Health_Score_Engine();
	}

	/**
	 * Default rule set.
	 *
	 * @return array<int, Diagnostic_Rule_Interface>
	 */
	public static function default_rules() {
		$rules = array(
			new Rules\Missing_Title_Rule(),
			new Rules\Missing_Description_Rule(),
			new Rules\Missing_Short_Description_Rule(),
			new Rules\Invalid_Price_Rule(),
			new Rules\Sale_Price_Consistency_Rule(),
			new Rules\Missing_Image_Rule(),
			new Rules\Invalid_Url_Rule(),
			new Rules\Unpublished_Product_Rule(),
			new Rules\Hidden_Visibility_Rule(),
			new Rules\Missing_Inventory_Rule(),
			new Rules\Out_Of_Stock_Rule(),
			new Rules\Incomplete_Variable_Product_Rule(),
			new Rules\Variation_Price_Rule(),
			new Rules\Variation_Attribute_Rule(),
			new Rules\Missing_Sku_Rule(),
			new Rules\Duplicate_Sku_Rule(),
			new Rules\Missing_Gtin_Rule(),
			new Rules\Missing_Brand_Rule(),
			new Rules\Missing_Category_Rule(),
		);

		/**
		 * Filter local diagnostic rules.
		 *
		 * @param array<int, Diagnostic_Rule_Interface> $rules Rules.
		 */
		return apply_filters( 'catalog_doctor_diagnostic_rules', $rules );
	}

	/**
	 * Scan snapshots. Does not write to WooCommerce.
	 *
	 * @param array<int, Product_Snapshot> $products Products.
	 * @return Scan_Result
	 */
	public function scan( array $products ) {
		return $this->finish_scan( $products, count( $products ) );
	}

	/**
	 * Scan a paged catalog without holding every snapshot in memory.
	 *
	 * @since 0.2.1
	 * @param callable $each_batch Receives batches via Product_Collector::each_batch.
	 * @return Scan_Result
	 */
	public function scan_batches( $each_batch ) {
		$count      = 0;
		$published  = 0;
		$bags       = array();
		$sku_by     = array();
		$sku_owners = array();

		$each_batch(
			function ( array $products ) use ( &$count, &$published, &$bags, &$sku_by, &$sku_owners ) {
				foreach ( $products as $product ) {
					if ( ! $product instanceof Product_Snapshot ) {
						continue;
					}
					++$count;
					if ( 'publish' === $product->status ) {
						++$published;
					}
				}

				foreach ( $this->rules as $rule ) {
					if ( ! $rule instanceof Diagnostic_Rule_Interface ) {
						continue;
					}

					if ( $rule instanceof Rules\Duplicate_Sku_Rule ) {
						$rule->accumulate( $products, $sku_by, $sku_owners );
						continue;
					}

					$issue = $rule->evaluate( $products );
					if ( $issue instanceof Issue ) {
						$this->merge_issue( $bags, $issue );
					}
				}

				return true;
			}
		);

		foreach ( $this->rules as $rule ) {
			if ( $rule instanceof Rules\Duplicate_Sku_Rule ) {
				$issue = $rule->finish( $sku_by, $sku_owners );
				if ( $issue instanceof Issue ) {
					$this->merge_issue( $bags, $issue );
				}
			}
		}

		$issues = array_values( $bags );
		if ( 0 === $count ) {
			return $this->empty_result();
		}

		$health                   = $this->score_engine->calculate( $issues, $published > 0 ? $published : $count );
		$result                   = new Scan_Result();
		$result->id               = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'scan_', true );
		$result->source           = Issue::SOURCE_LOCAL;
		$result->products_scanned = $count;
		$result->score            = $health->score;
		$result->band             = $health->band;
		$result->issues           = $issues;
		$result->created_at       = gmdate( 'c' );

		return $result;
	}

	/**
	 * Finish a single in-memory catalog scan.
	 *
	 * @since 0.2.1
	 * @param array<int, Product_Snapshot> $products Products.
	 * @param int                          $count    Count.
	 * @return Scan_Result
	 */
	private function finish_scan( array $products, $count ) {
		if ( $count < 1 ) {
			return $this->empty_result();
		}

		$issues = array();

		foreach ( $this->rules as $rule ) {
			if ( ! $rule instanceof Diagnostic_Rule_Interface ) {
				continue;
			}

			$issue = $rule->evaluate( $products );

			if ( $issue instanceof Issue ) {
				$issues[] = $issue;
			}
		}

		$published = 0;
		foreach ( $products as $product ) {
			if ( $product instanceof Product_Snapshot && 'publish' === $product->status ) {
				++$published;
			}
		}

		$health                   = $this->score_engine->calculate( $issues, $published > 0 ? $published : count( $products ) );
		$result                   = new Scan_Result();
		$result->id               = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'scan_', true );
		$result->source           = Issue::SOURCE_LOCAL;
		$result->products_scanned = count( $products );
		$result->score            = $health->score;
		$result->band             = $health->band;
		$result->issues           = $issues;
		$result->created_at       = gmdate( 'c' );

		return $result;
	}

	/**
	 * Empty catalog result.
	 *
	 * @since 0.2.1
	 * @return Scan_Result
	 */
	private function empty_result() {
		$result                   = new Scan_Result();
		$result->id               = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'scan_', true );
		$result->source           = Issue::SOURCE_LOCAL;
		$result->products_scanned = 0;
		$result->score            = null;
		$result->band             = 'empty';
		$result->issues           = array();
		$result->created_at       = gmdate( 'c' );

		return $result;
	}

	/**
	 * Merge a batch issue into the accumulator by rule id.
	 *
	 * Affected product counts sum across batches. Product IDs stay capped at 100 and
	 * sample rows at 20.
	 *
	 * @since 0.2.1
	 * @param array<string, Issue> $bags  Accumulator.
	 * @param Issue                $issue Issue.
	 * @return void
	 */
	public function merge_issue( array &$bags, Issue $issue ) {
		$id = (string) $issue->id;
		if ( ! isset( $bags[ $id ] ) ) {
			$issue->product_ids = array_slice( array_map( 'intval', $issue->product_ids ), 0, 100 );
			$issue->products    = array_slice( is_array( $issue->products ) ? $issue->products : array(), 0, 20 );
			$bags[ $id ]        = $issue;
			return;
		}

		$existing                    = $bags[ $id ];
		$existing->affected_products = (int) $existing->affected_products + (int) $issue->affected_products;

		$ids                   = array_values( array_unique( array_merge( $existing->product_ids, $issue->product_ids ) ) );
		$existing->product_ids = array_slice( array_map( 'intval', $ids ), 0, 100 );

		$products = array_merge( $existing->products, $issue->products );
		$seen     = array();
		$samples  = array();

		foreach ( $products as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$pid = (int) $row['id'];
			if ( isset( $seen[ $pid ] ) ) {
				continue;
			}
			$seen[ $pid ] = true;
			$samples[]    = $row;
			if ( count( $samples ) >= 20 ) {
				break;
			}
		}

		$existing->products = $samples;
	}
}
