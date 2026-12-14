<?php
/**
 * Normalized product snapshot used by local diagnostics (no customer PII).
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Product_Snapshot
 */
final class Product_Snapshot {

	/**
	 * Product ID.
	 *
	 * @var int
	 */
	public $id = 0;

	/**
	 * Product name.
	 *
	 * @var string
	 */
	public $name = '';

	/**
	 * Description.
	 *
	 * @var string
	 */
	public $description = '';

	/**
	 * Short description.
	 *
	 * @var string
	 */
	public $short_description = '';

	/**
	 * Product type.
	 *
	 * @var string
	 */
	public $type = '';

	/**
	 * Post status.
	 *
	 * @var string
	 */
	public $status = '';

	/**
	 * Catalog visibility.
	 *
	 * @var string
	 */
	public $catalog_visibility = '';

	/**
	 * SKU.
	 *
	 * @var string
	 */
	public $sku = '';

	/**
	 * Price string.
	 *
	 * @var string
	 */
	public $price = '';

	/**
	 * Regular price.
	 *
	 * @var string
	 */
	public $regular_price = '';

	/**
	 * Sale price.
	 *
	 * @var string
	 */
	public $sale_price = '';

	/**
	 * Currency code.
	 *
	 * @var string
	 */
	public $currency = '';

	/**
	 * Permalink.
	 *
	 * @var string
	 */
	public $permalink = '';

	/**
	 * Whether a featured image exists.
	 *
	 * @var bool
	 */
	public $has_image = false;

	/**
	 * Image URL.
	 *
	 * @var string
	 */
	public $image_url = '';

	/**
	 * Stock status.
	 *
	 * @var string
	 */
	public $stock_status = '';

	/**
	 * Manage stock.
	 *
	 * @var bool
	 */
	public $manage_stock = false;

	/**
	 * Stock quantity.
	 *
	 * @var int|null
	 */
	public $stock_quantity = null;

	/**
	 * Category names.
	 *
	 * @var array<int, string>
	 */
	public $categories = array();

	/**
	 * Attributes.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $attributes = array();

	/**
	 * GTIN if found.
	 *
	 * @var string
	 */
	public $gtin = '';

	/**
	 * Brand if found.
	 *
	 * @var string
	 */
	public $brand = '';

	/**
	 * Last modified GMT.
	 *
	 * @var string
	 */
	public $date_modified = '';

	/**
	 * Variations (variable products).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $variations = array();

	/**
	 * Export catalog fields for cloud sync (no PII).
	 *
	 * @return array<string, mixed>
	 */
	public function to_sync_array() {
		return array(
			'id'                 => $this->id,
			'sku'                => $this->sku,
			'name'               => $this->name,
			'description'        => $this->description,
			'short_description'  => $this->short_description,
			'price'              => $this->price,
			'sale_price'         => $this->sale_price,
			'regular_price'      => $this->regular_price,
			'currency'           => $this->currency,
			'stock_status'       => $this->stock_status,
			'stock_quantity'     => $this->stock_quantity,
			'product_type'       => $this->type,
			'status'             => $this->status,
			'catalog_visibility' => $this->catalog_visibility,
			'categories'         => $this->categories,
			'attributes'         => $this->attributes,
			'variations'         => $this->variations,
			'image_url'          => $this->image_url,
			'product_url'        => $this->permalink,
			'gtin'               => $this->gtin,
			'brand'              => $this->brand,
			'last_modified'      => $this->date_modified,
		);
	}
}
