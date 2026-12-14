<?php
/**
 * Preview and apply merchant-approved cloud suggestions.
 *
 * @package CatalogDoctor
 * @since 0.1.0
 */

namespace CatalogDoctor\REST;

use CatalogDoctor\API\Cloud_Job_Store;
use CatalogDoctor\Auth\Auth_Interface;
use CatalogDoctor\Security\Consent;
use CatalogDoctor\WooCommerce\Product_Fix_Service;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Class Fixes_Controller
 *
 * @since 0.1.0
 */
final class Fixes_Controller extends Controller {

	/**
	 * Auth.
	 *
	 * @var Auth_Interface
	 */
	private $auth;

	/**
	 * Fix service.
	 *
	 * @var Product_Fix_Service
	 */
	private $fixes;

	/**
	 * Cloud job / issues store.
	 *
	 * @var Cloud_Job_Store
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param Auth_Interface           $auth  Auth.
	 * @param Product_Fix_Service|null $fixes Fix service.
	 * @param Cloud_Job_Store|null     $jobs  Job store.
	 */
	public function __construct( Auth_Interface $auth, $fixes = null, $jobs = null ) {
		$this->auth  = $auth;
		$this->fixes = $fixes instanceof Product_Fix_Service ? $fixes : new Product_Fix_Service();
		$this->jobs  = $jobs instanceof Cloud_Job_Store ? $jobs : new Cloud_Job_Store();
	}

	/**
	 * {@inheritdoc}
	 */
	public function register() {
		add_action(
			'rest_api_init',
			function () {
				register_rest_route(
					self::NAMESPACE,
					'/products/preview-fix',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'preview' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);

				register_rest_route(
					self::NAMESPACE,
					'/products/apply-fix',
					array(
						'methods'             => 'POST',
						'callback'            => array( $this, 'apply' ),
						'permission_callback' => array( $this, 'permissions_check' ),
					)
				);
			}
		);
	}

	/**
	 * Preview a suggested edit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function preview( WP_REST_Request $request ) {
		$denied = $this->connection_denied();
		if ( $denied ) {
			return $denied;
		}

		$body   = $this->json_params( $request );
		$parsed = $this->parse_fix_body( $body );
		if ( empty( $parsed['ok'] ) ) {
			return new WP_REST_Response( $parsed, 400 );
		}

		$data = $this->fixes->preview( $parsed['product_id'], $parsed['field'], $parsed['after'] );

		return new WP_REST_Response( $data, ! empty( $data['ok'] ) ? 200 : 400 );
	}

	/**
	 * Apply a suggested edit after the merchant confirms.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function apply( WP_REST_Request $request ) {
		$denied = $this->connection_denied();
		if ( $denied ) {
			return $denied;
		}

		$body   = $this->json_params( $request );
		$parsed = $this->parse_fix_body( $body );
		if ( empty( $parsed['ok'] ) ) {
			return new WP_REST_Response( $parsed, 400 );
		}

		$before = array_key_exists( 'before', $body ) ? (string) $body['before'] : null;
		$data   = $this->fixes->apply(
			$parsed['product_id'],
			$parsed['field'],
			$parsed['after'],
			$before
		);

		if ( ! empty( $data['ok'] ) ) {
			$job           = $this->jobs->mark_suggestion_applied( $parsed['product_id'], $parsed['field'] );
			$data['cloud'] = array(
				'issues'   => isset( $job['issues'] ) && is_array( $job['issues'] ) ? $job['issues'] : array(),
				'findings' => isset( $job['findings'] ) ? (int) $job['findings'] : 0,
				'score'    => is_numeric( $job['score'] ?? null ) ? (int) $job['score'] : null,
				'band'     => isset( $job['band'] ) ? (string) $job['band'] : '',
			);
		}

		return new WP_REST_Response( $data, ! empty( $data['ok'] ) ? 200 : 400 );
	}

	/**
	 * Require consent + connection. Plan checks live in Catalog Doctor Cloud only.
	 *
	 * @return WP_REST_Response|null
	 */
	private function connection_denied() {
		if ( ! Consent::allows_outbound() || ! $this->auth->is_connected() ) {
			return new WP_REST_Response(
				array(
					'ok'      => false,
					'error'   => 'not_connected',
					'message' => __( 'Connect Catalog Doctor to apply suggested edits.', 'nexbrin-catalog-doctor-for-woocommerce' ),
				),
				403
			);
		}

		return null;
	}

	/**
	 * Validate the body against a suggestion stored from the last cloud result.
	 *
	 * @param array<string, mixed> $body Request body.
	 * @return array<string, mixed>
	 */
	private function parse_fix_body( array $body ) {
		$product_id    = isset( $body['product_id'] ) ? (int) $body['product_id'] : 0;
		$field         = isset( $body['field'] ) ? sanitize_key( (string) $body['field'] ) : '';
		$after         = isset( $body['after'] ) ? (string) $body['after'] : '';
		$suggestion_id = isset( $body['suggestion_id'] ) ? sanitize_text_field( (string) $body['suggestion_id'] ) : '';

		$stored_after = $this->jobs->has_matching_suggestion( $product_id, $field, $after, $suggestion_id );
		if ( false === $stored_after ) {
			return array(
				'ok'      => false,
				'error'   => 'unknown_suggestion',
				'message' => __( 'This suggestion is out of date. Sync the catalog again to get a fresh Catalog Doctor suggested edit.', 'nexbrin-catalog-doctor-for-woocommerce' ),
			);
		}

		return array(
			'ok'         => true,
			'product_id' => $product_id,
			'field'      => $field,
			'after'      => $stored_after,
		);
	}
}
