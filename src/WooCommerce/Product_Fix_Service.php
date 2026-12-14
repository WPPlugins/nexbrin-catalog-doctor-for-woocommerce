<?php
/**
 * Apply merchant-approved catalog edits from a cloud suggestion payload.
 *
 * @package CatalogDoctor
 * @since 0.1.0
 */

namespace CatalogDoctor\WooCommerce;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Class Product_Fix_Service
 *
 * @since 0.1.0
 */
final class Product_Fix_Service {

	/**
	 * Fields the plugin may write after explicit approval.
	 *
	 * @since 0.1.0
	 * @var array<int, string>
	 */
	const ALLOWED_FIELDS = array( 'name', 'description' );

	/**
	 * Whether a field may be written.
	 *
	 * @since 0.1.0
	 * @param string $field Field.
	 * @return bool
	 */
	public static function is_allowed_field( $field ) {
		return in_array( (string) $field, self::ALLOWED_FIELDS, true );
	}

	/**
	 * Sanitize a suggested value.
	 *
	 * @since 0.1.0
	 * @param string $field Field.
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function sanitize_value( $field, $value ) {
		$value = (string) $value;

		if ( 'description' === $field ) {
			return wp_kses_post( $value );
		}

		return sanitize_text_field( $value );
	}

	/**
	 * Normalize text so stale checks compare like with like.
	 *
	 * Decodes entities, strips tags for descriptions, trims, and collapses whitespace.
	 *
	 * @since 0.2.1
	 * @param string $field Field.
	 * @param string $value Raw or sanitized value.
	 * @return string
	 */
	public static function normalize_for_compare( $field, $value ) {
		$value = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		if ( 'description' === $field ) {
			$value = wp_strip_all_tags( $value );
		}

		$value = sanitize_text_field( $value );
		$value = preg_replace( '/\s+/u', ' ', $value );

		return trim( (string) $value );
	}

	/**
	 * Preview current vs suggested without writing.
	 *
	 * @since 0.1.0
	 * @param int    $product_id Product ID.
	 * @param string $field      Field.
	 * @param string $after      Suggested value.
	 * @return array<string, mixed>
	 */
	public function preview( $product_id, $field, $after ) {
		$product_id = (int) $product_id;
		$field      = (string) $field;
		$after      = self::sanitize_value( $field, $after );

		if ( $product_id <= 0 ) {
			return $this->error( 'invalid_product', __( 'That product could not be found.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( ! self::is_allowed_field( $field ) ) {
			return $this->error( 'invalid_field', __( 'This field cannot be edited from Catalog Doctor.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( '' === $after ) {
			return $this->error( 'empty_value', __( 'The suggested edit is empty.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof WC_Product ) {
			return $this->error( 'invalid_product', __( 'That product could not be found.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( ! $this->user_can_edit( $product_id ) ) {
			return $this->error( 'forbidden', __( 'You do not have permission to edit this product.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$before = $this->read_field( $product, $field );

		return array(
			'ok'      => true,
			'product' => array(
				'id'   => $product_id,
				'name' => (string) $product->get_name(),
				'sku'  => (string) $product->get_sku(),
			),
			'field'   => $field,
			'before'  => $before,
			'after'   => $after,
		);
	}

	/**
	 * Write an approved suggestion to WooCommerce.
	 *
	 * @since 0.1.0
	 * @param int         $product_id Product ID.
	 * @param string      $field      Field.
	 * @param string      $after      Suggested value.
	 * @param string|null $before     Expected current value from the cloud suggestion.
	 * @return array<string, mixed>
	 */
	public function apply( $product_id, $field, $after, $before = null ) {
		$preview = $this->preview( $product_id, $field, $after );
		if ( empty( $preview['ok'] ) ) {
			return $preview;
		}

		$product = wc_get_product( (int) $product_id );
		if ( ! $product instanceof WC_Product ) {
			return $this->error( 'invalid_product', __( 'That product could not be found.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$value    = (string) $preview['after'];
		$field    = (string) $preview['field'];
		$current  = $this->read_field( $product, $field );
		$expected = null !== $before && '' !== (string) $before
			? (string) $before
			: (string) $preview['before'];

		if ( self::normalize_for_compare( $field, $current ) !== self::normalize_for_compare( $field, $expected ) ) {
			return $this->error( 'stale_value', __( 'This product changed before the edit was applied. Preview it again.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		if ( 'name' === $preview['field'] ) {
			$product->set_name( $value );
		} elseif ( 'description' === $preview['field'] ) {
			$product->set_description( $value );
		} else {
			return $this->error( 'invalid_field', __( 'This field cannot be edited from Catalog Doctor.', 'nexbrin-catalog-doctor-for-woocommerce' ) );
		}

		$product->save();

		return array(
			'ok'      => true,
			'applied' => true,
			'product' => array(
				'id'   => (int) $product->get_id(),
				'name' => (string) $product->get_name(),
				'sku'  => (string) $product->get_sku(),
			),
			'field'   => $preview['field'],
			'before'  => $preview['before'],
			'after'   => $value,
		);
	}

	/**
	 * Current field value.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $field   Field.
	 * @return string
	 */
	private function read_field( WC_Product $product, $field ) {
		if ( 'description' === $field ) {
			return (string) $product->get_description();
		}

		return (string) $product->get_name();
	}

	/**
	 * Whether the current user may edit the product.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function user_can_edit( $product_id ) {
		return current_user_can( 'edit_post', $product_id );
	}

	/**
	 * Error payload.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return array<string, mixed>
	 */
	private function error( $code, $message ) {
		return array(
			'ok'      => false,
			'error'   => $code,
			'message' => $message,
		);
	}
}
