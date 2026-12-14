<?php
/**
 * Deterministic local health score. Isolated from UI and from cloud/AI scoring.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Diagnostics;

defined( 'ABSPATH' ) || exit;

/**
 * Class Health_Score_Engine
 */
final class Health_Score_Engine {

	/**
	 * Config.
	 *
	 * @var array<string, mixed>
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $config Optional config overrides.
	 */
	public function __construct( array $config = array() ) {
		$defaults = array(
			'weights' => array(
				Issue::SEVERITY_CRITICAL => 10,
				Issue::SEVERITY_HIGH     => 5,
				Issue::SEVERITY_MEDIUM   => 2,
				Issue::SEVERITY_LOW      => 1,
				Issue::SEVERITY_INFO     => 0,
			),
			'caps'    => array(
				Issue::SEVERITY_CRITICAL => 25,
				Issue::SEVERITY_HIGH     => 15,
				Issue::SEVERITY_MEDIUM   => 10,
				Issue::SEVERITY_LOW      => 5,
				Issue::SEVERITY_INFO     => 0,
			),
			'bands'   => array(
				array(
					'max'   => 39,
					'label' => 'critical',
				),
				array(
					'max'   => 59,
					'label' => 'poor',
				),
				array(
					'max'   => 79,
					'label' => 'needs_attention',
				),
				array(
					'max'   => 94,
					'label' => 'good',
				),
				array(
					'max'   => 100,
					'label' => 'excellent',
				),
			),
		);

		/**
		 * Filter local health-score configuration.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		$this->config = apply_filters( 'catalog_doctor_health_score_config', wp_parse_args( $config, $defaults ) );
	}

	/**
	 * Calculate a local score from local issues only.
	 *
	 * @param array<int, Issue> $issues        Issues.
	 * @param int               $product_count Products scanned.
	 * @return Health_Score
	 */
	public function calculate( array $issues, $product_count ) {
		$product_count = (int) $product_count;

		if ( $product_count <= 0 ) {
			return new Health_Score( null, 'empty' );
		}

		$score = 100;

		foreach ( $issues as $issue ) {
			if ( ! $issue instanceof Issue ) {
				continue;
			}

			if ( Issue::SOURCE_LOCAL !== $issue->source ) {
				continue;
			}

			$severity = $issue->severity;
			$weight   = isset( $this->config['weights'][ $severity ] ) ? (int) $this->config['weights'][ $severity ] : 1;
			$cap      = isset( $this->config['caps'][ $severity ] ) ? (int) $this->config['caps'][ $severity ] : 10;

			if ( $weight <= 0 || $cap <= 0 ) {
				continue;
			}

			$affected  = max( 0, (int) $issue->affected_products );
			$share     = min( 1, $affected / $product_count );
			$deduction = (int) round( $cap * $share );

			if ( $affected > 0 && $deduction < 1 ) {
				$deduction = 1;
			}

			$score -= $deduction;
		}

		$score = max( 0, min( 100, (int) round( $score ) ) );

		return new Health_Score( $score, $this->band_for( $score ) );
	}

	/**
	 * Map score to band.
	 *
	 * @param int $score Score.
	 * @return string
	 */
	private function band_for( $score ) {
		foreach ( $this->config['bands'] as $band ) {
			if ( $score <= (int) $band['max'] ) {
				return (string) $band['label'];
			}
		}

		return 'excellent';
	}
}
