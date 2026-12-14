<?php
/**
 * Variations missing required attributes.
 *
 * Parent attributes use WooCommerce's stored name (taxonomy slug like `pa_size`,
 * or a custom label). Variation attribute keys use `sanitize_title( name )` for
 * custom attributes and the taxonomy slug for global attributes. This rule matches
 * both forms.
 *
 * An empty attribute value on a variation is WooCommerce “Any” and is valid. The
 * check fails only when a required variation attribute key is absent.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Variation_Attribute_Rule
 */
final class Variation_Attribute_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'variation_missing_attributes';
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
		return __( 'Variations missing attributes', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Each variation should define the attributes that distinguish it (size, color, and so on).', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'variation_attributes';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Assign attribute values to every variation.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( 'variable' !== $product->type ) {
			return false;
		}

		$required_groups = array();
		foreach ( $product->attributes as $attribute ) {
			if ( ! is_array( $attribute ) || empty( $attribute['variation'] ) ) {
				continue;
			}

			$keys = self::attribute_keys( $attribute );
			if ( ! empty( $keys ) ) {
				$required_groups[] = $keys;
			}
		}

		if ( empty( $required_groups ) ) {
			return false;
		}

		foreach ( $product->variations as $variation ) {
			if ( ! is_array( $variation ) || ( isset( $variation['enabled'] ) && empty( $variation['enabled'] ) ) ) {
				continue;
			}

			$attrs = isset( $variation['attributes'] ) && is_array( $variation['attributes'] ) ? $variation['attributes'] : array();

			foreach ( $required_groups as $keys ) {
				$present = false;
				foreach ( $keys as $key ) {
					if ( self::has_attribute_key( $attrs, $key ) ) {
						$present = true;
						break;
					}
				}
				if ( ! $present ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Candidate keys for one parent attribute (name, slug, attribute_ prefix).
	 *
	 * @since 0.2.1
	 * @param array<string, mixed> $attribute Parent attribute payload.
	 * @return array<int, string>
	 */
	public static function attribute_keys( array $attribute ) {
		$keys = array();
		$name = isset( $attribute['name'] ) ? (string) $attribute['name'] : '';
		$slug = isset( $attribute['slug'] ) ? (string) $attribute['slug'] : '';

		if ( '' === $slug && '' !== $name ) {
			$slug = function_exists( 'sanitize_title' ) ? sanitize_title( $name ) : strtolower( preg_replace( '/[^a-z0-9]+/i', '-', $name ) );
		}

		foreach ( array( $name, $slug ) as $raw ) {
			$raw = trim( (string) $raw );
			if ( '' === $raw ) {
				continue;
			}
			$keys[] = $raw;
			$keys[] = 'attribute_' . $raw;
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Whether the variation attribute map includes this key.
	 *
	 * Empty string values count as present (WooCommerce “Any”).
	 *
	 * @since 0.2.1
	 * @param array<string, mixed> $attrs Variation attributes.
	 * @param string               $key   Candidate key.
	 * @return bool
	 */
	public static function has_attribute_key( array $attrs, $key ) {
		return array_key_exists( $key, $attrs );
	}
}
