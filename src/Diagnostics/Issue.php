<?php
/**
 * Diagnostic issue DTO.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Issue
 */
final class Issue {

	const SEVERITY_CRITICAL = 'critical';
	const SEVERITY_HIGH     = 'high';
	const SEVERITY_MEDIUM   = 'medium';
	const SEVERITY_LOW      = 'low';
	const SEVERITY_INFO     = 'info';

	const SOURCE_LOCAL = 'local';
	const SOURCE_CLOUD = 'cloud';

	/**
	 * Issue id / code.
	 *
	 * @var string
	 */
	public $id = '';

	/**
	 * Severity.
	 *
	 * @var string
	 */
	public $severity = self::SEVERITY_MEDIUM;

	/**
	 * Machine code.
	 *
	 * @var string
	 */
	public $code = '';

	/**
	 * Title.
	 *
	 * @var string
	 */
	public $title = '';

	/**
	 * Description.
	 *
	 * @var string
	 */
	public $description = '';

	/**
	 * Affected product count.
	 *
	 * @var int
	 */
	public $affected_products = 0;

	/**
	 * Sample product IDs.
	 *
	 * @var array<int, int>
	 */
	public $product_ids = array();

	/**
	 * Sample product rows for the issue table (id, name, sku).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $products = array();

	/**
	 * Field name.
	 *
	 * @var string
	 */
	public $field = '';

	/**
	 * Source of the issue: local or cloud.
	 *
	 * @var string
	 */
	public $source = self::SOURCE_LOCAL;

	/**
	 * Whether a safe automated fix exists. V1 local issues are read-only.
	 *
	 * @var bool
	 */
	public $fixable = false;

	/**
	 * Recommendation.
	 *
	 * @var string
	 */
	public $recommendation = '';

	/**
	 * Cloud diagnosis copy (optional).
	 *
	 * @var string
	 */
	public $diagnosis = '';

	/**
	 * Optional suggested edit from the cloud.
	 *
	 * @var array<string, mixed>
	 */
	public $suggestion = array();

	/**
	 * Convert to array.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'id'                => $this->id,
			'severity'          => $this->severity,
			'code'              => $this->code,
			'title'             => $this->title,
			'description'       => $this->description,
			'affected_products' => $this->affected_products,
			'product_ids'       => array_values( array_map( 'intval', $this->product_ids ) ),
			'products'          => $this->products,
			'field'             => $this->field,
			'source'            => $this->source,
			'fixable'           => (bool) $this->fixable,
			'recommendation'    => $this->recommendation,
			'diagnosis'         => $this->diagnosis,
			'suggestion'        => $this->suggestion,
		);
	}

	/**
	 * Build from a rule and matching IDs.
	 *
	 * @param Diagnostic_Rule_Interface    $rule      Rule.
	 * @param array<int, int>              $ids       Product IDs.
	 * @param array<int, Product_Snapshot> $snapshots Failed product snapshots.
	 * @return Issue
	 */
	public static function from_rule( Diagnostic_Rule_Interface $rule, array $ids, array $snapshots = array() ) {
		$issue                    = new self();
		$issue->id                = $rule->id();
		$issue->code              = $rule->id();
		$issue->severity          = $rule->severity();
		$issue->title             = $rule->title();
		$issue->description       = $rule->description();
		$issue->field             = $rule->field();
		$issue->recommendation    = $rule->recommendation();
		$issue->source            = self::SOURCE_LOCAL;
		$issue->fixable           = false;
		$issue->affected_products = count( $ids );
		$issue->product_ids       = array_slice( array_map( 'intval', $ids ), 0, 100 );
		$issue->products          = self::sample_products( $issue->product_ids, $snapshots );

		return $issue;
	}

	/**
	 * Hydrate from array (cloud or stored).
	 *
	 * @param array<string, mixed> $data Data.
	 * @return Issue
	 */
	public static function from_array( array $data ) {
		$severities = array(
			self::SEVERITY_CRITICAL,
			self::SEVERITY_HIGH,
			self::SEVERITY_MEDIUM,
			self::SEVERITY_LOW,
			self::SEVERITY_INFO,
		);
		$severity   = isset( $data['severity'] ) ? sanitize_key( (string) $data['severity'] ) : self::SEVERITY_MEDIUM;
		if ( ! in_array( $severity, $severities, true ) ) {
			$severity = self::SEVERITY_MEDIUM;
		}

		$source = isset( $data['source'] ) ? sanitize_key( (string) $data['source'] ) : self::SOURCE_CLOUD;
		if ( ! in_array( $source, array( self::SOURCE_LOCAL, self::SOURCE_CLOUD ), true ) ) {
			$source = self::SOURCE_CLOUD;
		}

		$issue                    = new self();
		$issue->id                = isset( $data['id'] ) ? sanitize_key( (string) $data['id'] ) : '';
		$issue->code              = isset( $data['code'] ) ? sanitize_key( (string) $data['code'] ) : $issue->id;
		$issue->severity          = $severity;
		$issue->title             = isset( $data['title'] ) ? sanitize_text_field( (string) $data['title'] ) : '';
		$issue->description       = isset( $data['description'] ) ? sanitize_text_field( (string) $data['description'] ) : '';
		$issue->field             = isset( $data['field'] ) ? sanitize_key( (string) $data['field'] ) : '';
		$issue->recommendation    = isset( $data['recommendation'] ) ? sanitize_text_field( (string) $data['recommendation'] ) : '';
		$issue->source            = $source;
		$issue->fixable           = ! empty( $data['fixable'] );
		$issue->affected_products = isset( $data['affected_products'] ) ? max( 0, (int) $data['affected_products'] ) : 0;
		$issue->product_ids       = isset( $data['product_ids'] ) && is_array( $data['product_ids'] ) ? array_map( 'intval', $data['product_ids'] ) : array();
		$issue->products          = self::normalize_product_rows( isset( $data['products'] ) && is_array( $data['products'] ) ? $data['products'] : array(), $issue->product_ids );
		$issue->diagnosis         = isset( $data['diagnosis'] ) ? sanitize_textarea_field( (string) $data['diagnosis'] ) : '';
		$issue->suggestion        = self::sanitize_suggestion( isset( $data['suggestion'] ) && is_array( $data['suggestion'] ) ? $data['suggestion'] : array() );

		return $issue;
	}

	/**
	 * Keep only the fields a merchant can preview.
	 *
	 * @since 0.2.1
	 * @param array<string, mixed> $suggestion Raw suggestion.
	 * @return array<string, string>
	 */
	private static function sanitize_suggestion( array $suggestion ) {
		$field = isset( $suggestion['field'] ) ? sanitize_key( (string) $suggestion['field'] ) : '';
		if ( ! in_array( $field, array( 'name', 'description' ), true ) ) {
			return array();
		}

		$after = isset( $suggestion['after'] ) ? (string) $suggestion['after'] : '';
		$after = 'description' === $field ? wp_kses_post( $after ) : sanitize_text_field( $after );

		if ( '' === $after ) {
			return array();
		}

		$clean = array(
			'field' => $field,
			'after' => $after,
		);

		if ( isset( $suggestion['id'] ) ) {
			$sid = sanitize_text_field( (string) $suggestion['id'] );
			if ( '' !== $sid ) {
				$clean['id'] = $sid;
			}
		}

		if ( isset( $suggestion['before'] ) ) {
			$before = 'description' === $field ? wp_kses_post( (string) $suggestion['before'] ) : sanitize_text_field( (string) $suggestion['before'] );
			if ( '' !== $before ) {
				$clean['before'] = $before;
			}
		}

		return $clean;
	}

	/**
	 * Build sample rows from snapshots.
	 *
	 * @param array<int, int>              $ids       Sample IDs.
	 * @param array<int, Product_Snapshot> $snapshots Snapshots.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sample_products( array $ids, array $snapshots ) {
		$by_id = array();

		foreach ( $snapshots as $snapshot ) {
			if ( ! $snapshot instanceof Product_Snapshot ) {
				continue;
			}

			$by_id[ (int) $snapshot->id ] = $snapshot;
		}

		$rows = array();

		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$name = '';
			$sku  = '';

			if ( isset( $by_id[ $id ] ) ) {
				$name = (string) $by_id[ $id ]->name;
				$sku  = (string) $by_id[ $id ]->sku;
			}

			$rows[] = array(
				'id'   => $id,
				'name' => $name,
				'sku'  => $sku,
			);
		}

		return $rows;
	}

	/**
	 * Normalize stored or API product rows.
	 *
	 * @param array<int, mixed> $rows Raw rows.
	 * @param array<int, int>   $ids  Fallback IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_product_rows( array $rows, array $ids ) {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id <= 0 ) {
				continue;
			}

			$item = array(
				'id'   => $id,
				'name' => isset( $row['name'] ) ? (string) $row['name'] : '',
				'sku'  => isset( $row['sku'] ) ? (string) $row['sku'] : '',
			);

			if ( isset( $row['suggestion'] ) && is_array( $row['suggestion'] ) ) {
				$clean = self::sanitize_suggestion( $row['suggestion'] );
				if ( ! empty( $clean ) ) {
					$item['suggestion'] = $clean;
				}
			}

			$out[] = $item;
		}

		if ( ! empty( $out ) ) {
			return $out;
		}

		return array_map(
			static function ( $id ) {
				return array(
					'id'   => (int) $id,
					'name' => '',
					'sku'  => '',
				);
			},
			$ids
		);
	}
}
