<?php
/**
 * Missing featured image.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics\Rules;

use CatalogDoctor\Diagnostics\Abstract_Rule;
use CatalogDoctor\Diagnostics\Issue;
use CatalogDoctor\Diagnostics\Product_Snapshot;

defined( 'ABSPATH' ) || exit;

/**
 * Class Missing_Image_Rule
 */
final class Missing_Image_Rule extends Abstract_Rule {

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'missing_image';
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
		return __( 'Missing product image', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function description() {
		return __( 'Shopping feeds typically require at least one real product image (not a placeholder).', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function field() {
		return 'image';
	}

	/**
	 * {@inheritdoc}
	 */
	public function recommendation() {
		return __( 'Add a featured image with a publicly accessible URL.', 'nexbrin-catalog-doctor-for-woocommerce' );
	}

	/**
	 * Whether this product fails the check.
	 *
	 * @param Product_Snapshot $product Product.
	 * @return bool
	 */
	protected function fails( Product_Snapshot $product ) {
		if ( ! $product->has_image || '' === $product->image_url ) {
			return true;
		}

		return self::is_placeholder_image_url( $product->image_url );
	}

	/**
	 * Whether a URL is the WooCommerce (or theme) placeholder image.
	 *
	 * Merchants often assign the stock placeholder as the featured image; feeds still treat that as missing.
	 *
	 * @since 0.2.3
	 * @param string $url Image URL.
	 * @return bool
	 */
	public static function is_placeholder_image_url( $url ) {
		$url = strtolower( (string) $url );
		if ( '' === $url ) {
			return true;
		}

		if ( false !== strpos( $url, 'woocommerce-placeholder' ) || false !== strpos( $url, 'placeholder.png' ) || false !== strpos( $url, 'placeholder.jpg' ) ) {
			return true;
		}

		if ( function_exists( 'wc_placeholder_img_src' ) ) {
			$placeholder = (string) wc_placeholder_img_src();
			if ( '' !== $placeholder && self::urls_match( $url, $placeholder ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Compare image URLs ignoring scheme and query strings.
	 *
	 * @since 0.2.3
	 * @param string $left  First URL.
	 * @param string $right Second URL.
	 * @return bool
	 */
	private static function urls_match( $left, $right ) {
		$normalize = static function ( $value ) {
			$path = (string) wp_parse_url( strtolower( (string) $value ), PHP_URL_PATH );

			return untrailingslashit( $path );
		};

		$left_path  = $normalize( $left );
		$right_path = $normalize( $right );

		if ( '' === $left_path || '' === $right_path ) {
			return strtolower( (string) $left ) === strtolower( (string) $right );
		}

		return $left_path === $right_path;
	}
}
