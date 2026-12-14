<?php
/**
 * Local scan result.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Scan_Result
 */
final class Scan_Result {

	/**
	 * Scan id.
	 *
	 * @var string
	 */
	public $id = '';

	/**
	 * Source.
	 *
	 * @var string
	 */
	public $source = Issue::SOURCE_LOCAL;

	/**
	 * Products scanned.
	 *
	 * @var int
	 */
	public $products_scanned = 0;

	/**
	 * Health score.
	 *
	 * @var int
	 */
	public $score = 0;

	/**
	 * Band.
	 *
	 * @var string
	 */
	public $band = '';

	/**
	 * Issues.
	 *
	 * @var array<int, Issue>
	 */
	public $issues = array();

	/**
	 * Created at GMT.
	 *
	 * @var string
	 */
	public $created_at = '';

	/**
	 * Array form for REST/UI.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		$issues        = array();
		$critical      = 0;
		$warnings      = 0;
		$opportunities = 0;

		foreach ( $this->issues as $issue ) {
			$issues[] = $issue->to_array();

			if ( Issue::SEVERITY_CRITICAL === $issue->severity ) {
				++$critical;
			} elseif ( in_array( $issue->severity, array( Issue::SEVERITY_HIGH, Issue::SEVERITY_MEDIUM ), true ) ) {
				++$warnings;
			} else {
				++$opportunities;
			}
		}

		return array(
			'id'               => $this->id,
			'source'           => $this->source,
			'products_scanned' => $this->products_scanned,
			'score'            => $this->score,
			'band'             => $this->band,
			'critical_issues'  => $critical,
			'warnings'         => $warnings,
			'opportunities'    => $opportunities,
			'issues'           => $issues,
			'created_at'       => $this->created_at,
		);
	}
}
