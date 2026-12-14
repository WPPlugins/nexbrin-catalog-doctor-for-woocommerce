<?php
/**
 * Health score value object.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Health_Score
 */
final class Health_Score {

	/**
	 * Numeric score 0-100, or null when the catalog has no products.
	 *
	 * @var int|null
	 */
	public $score;

	/**
	 * Band label.
	 *
	 * @var string
	 */
	public $band;

	/**
	 * Constructor.
	 *
	 * @param int|null $score Score. Null means there are no products to score.
	 * @param string   $band  Band.
	 */
	public function __construct( $score, $band ) {
		$this->score = null === $score ? null : max( 0, min( 100, (int) $score ) );
		$this->band  = (string) $band;
	}

	/**
	 * Array form.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'score' => $this->score,
			'band'  => $this->band,
		);
	}
}
