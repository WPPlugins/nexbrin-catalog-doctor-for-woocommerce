<?php
/**
 * Plugin settings stored in a single option.
 *
 * @package CatalogDoctor
 */

namespace CatalogDoctor\Settings;

use CatalogDoctor\API\Mock\Plans;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings_Repository
 */
final class Settings_Repository {

	const OPTION_KEY = 'catalog_doctor_settings';

	const DB_VERSION_OPTION = 'catalog_doctor_db_version';

	const DB_VERSION = '0.2.8';

	const PRODUCTION_API_URL = 'https://api.catalogdoctorforwoocommerce.com';

	const PRODUCTION_APP_URL = 'https://app.catalogdoctorforwoocommerce.com';

	const PRODUCTION_PRIVACY_URL = 'https://nexbrin.com/privacy-policy/';

	const PRODUCTION_TERMS_URL = 'https://nexbrin.com/terms-of-service/';

	const STAGING_API_URL = 'https://staging-api.catalogdoctorforwoocommerce.com';

	const STAGING_APP_URL = 'https://staging-app.catalogdoctorforwoocommerce.com';

	const STAGING_PRIVACY_URL = 'https://dev.nexbrin.com/privacy-policy/';

	const STAGING_TERMS_URL = 'https://dev.nexbrin.com/terms-of-service/';

	/**
	 * Default settings. Host URLs are not persisted; see api_base_url() / app_url() etc.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'mock_mode'           => false,
			'mock_plan'           => 'starter',
			'sync_drafts_private' => false,
		);
	}

	/**
	 * Drop legacy persisted host URLs once per DB_VERSION bump.
	 *
	 * API/app/legal hosts are resolved from constants + WP_ENVIRONMENT_TYPE, not options.
	 *
	 * @since 0.2.1
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( (string) get_option( self::DB_VERSION_OPTION, '' ) === self::DB_VERSION ) {
			return;
		}

		$stored = get_option( self::OPTION_KEY, null );

		if ( is_array( $stored ) ) {
			$changed = false;

			foreach ( array( 'api_base_url', 'app_url', 'privacy_policy_url', 'terms_url' ) as $locked ) {
				if ( array_key_exists( $locked, $stored ) ) {
					unset( $stored[ $locked ] );
					$changed = true;
				}
			}

			if ( $changed ) {
				update_option( self::OPTION_KEY, $stored, false );
			}
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Whether a URL host is a staging-* Catalog Doctor host saved by an older build.
	 *
	 * @since 0.2.1
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_staging_host( $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		return '' !== $host && 0 === strpos( strtolower( $host ), 'staging-' );
	}

	/**
	 * Get all settings.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		$stored = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		unset( $stored['api_base_url'], $stored['app_url'], $stored['privacy_policy_url'], $stored['terms_url'] );

		$settings                        = wp_parse_args( $stored, self::defaults() );
		$settings['api_base_url']        = $this->api_base_url();
		$settings['app_url']             = $this->app_url();
		$settings['privacy_policy_url']  = $this->privacy_policy_url();
		$settings['terms_url']           = $this->terms_url();
		$settings['environment']         = self::environment_type();
		$settings['using_staging_hosts'] = self::environment_uses_staging_hosts();

		/**
		 * Filter Catalog Doctor settings.
		 *
		 * @param array<string, mixed> $settings Settings.
		 */
		return apply_filters( 'catalog_doctor_settings', $settings );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key           Setting key.
	 * @param mixed  $default_value Default.
	 * @return mixed
	 */
	public function get( $key, $default_value = null ) {
		$all = $this->all();

		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}

		return $default_value;
	}

	/**
	 * Persist a subset of settings.
	 *
	 * @param array<string, mixed> $values Values.
	 * @return array<string, mixed>
	 */
	public function update( array $values ) {
		// Host URLs are locked; never persist merchant overrides.
		unset(
			$values['api_base_url'],
			$values['app_url'],
			$values['privacy_policy_url'],
			$values['terms_url'],
			$values['environment'],
			$values['using_staging_hosts']
		);

		$allowed = array_intersect_key( $values, self::defaults() );

		if ( isset( $allowed['sync_drafts_private'] ) ) {
			$allowed['sync_drafts_private'] = (bool) $allowed['sync_drafts_private'];
		}

		if ( ! $this->is_debug() ) {
			unset( $allowed['mock_mode'], $allowed['mock_plan'] );
		} elseif ( isset( $allowed['mock_mode'] ) ) {
			$allowed['mock_mode'] = (bool) $allowed['mock_mode'];
		}

		if ( isset( $allowed['mock_plan'] ) ) {
			if ( class_exists( Plans::class ) ) {
				$allowed['mock_plan'] = Plans::normalize( (string) $allowed['mock_plan'] );
			} else {
				unset( $allowed['mock_plan'] );
			}
		}

		if ( isset( $allowed['mock_mode'] ) && ! class_exists( '\CatalogDoctor\API\Mock_Client' ) ) {
			unset( $allowed['mock_mode'] );
		}

		$current = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		unset(
			$current['api_base_url'],
			$current['app_url'],
			$current['privacy_policy_url'],
			$current['terms_url'],
			$current['environment'],
			$current['using_staging_hosts']
		);

		$merged = wp_parse_args( $allowed, wp_parse_args( $current, self::defaults() ) );
		unset(
			$merged['api_base_url'],
			$merged['app_url'],
			$merged['privacy_policy_url'],
			$merged['terms_url'],
			$merged['environment'],
			$merged['using_staging_hosts']
		);

		update_option( self::OPTION_KEY, $merged, false );

		return $this->all();
	}

	/**
	 * Resolved API base URL (constant, then WP environment, then production, then filter).
	 *
	 * @return string
	 */
	public function api_base_url() {
		if ( defined( 'CATALOG_DOCTOR_API_BASE_URL' ) && CATALOG_DOCTOR_API_BASE_URL ) {
			$url = untrailingslashit( (string) CATALOG_DOCTOR_API_BASE_URL );
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_API_URL;
		} else {
			$url = self::PRODUCTION_API_URL;
		}

		/**
		 * Resolved Catalog Doctor API origin. Constant wins before this filter.
		 *
		 * @since 0.2.1
		 * @param string $url API base URL without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'catalog_doctor_api_base_url', $url ) );
	}

	/**
	 * API base URL is never editable in Settings (constant / environment / filter only).
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public function can_edit_api_base_url() {
		return false;
	}

	/**
	 * Catalog Doctor merchant app origin (pairing / account).
	 *
	 * @since 0.2.2
	 * @return string
	 */
	public function app_url() {
		if ( defined( 'CATALOG_DOCTOR_APP_URL' ) && CATALOG_DOCTOR_APP_URL ) {
			$url = untrailingslashit( (string) CATALOG_DOCTOR_APP_URL );
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_APP_URL;
		} else {
			$url = self::PRODUCTION_APP_URL;
		}

		/**
		 * Catalog Doctor app URL (pairing and account).
		 *
		 * @since 0.2.2
		 * @param string $url App origin without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'catalog_doctor_app_url', $url ) );
	}

	/**
	 * Privacy Policy URL shown in consent and Settings.
	 *
	 * @since 0.2.2
	 * @return string
	 */
	public function privacy_policy_url() {
		if ( defined( 'CATALOG_DOCTOR_PRIVACY_POLICY_URL' ) && CATALOG_DOCTOR_PRIVACY_POLICY_URL ) {
			$url = (string) CATALOG_DOCTOR_PRIVACY_POLICY_URL;
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_PRIVACY_URL;
		} else {
			$url = self::PRODUCTION_PRIVACY_URL;
		}

		/**
		 * Privacy Policy URL.
		 *
		 * @since 0.2.2
		 * @param string $url Absolute URL.
		 */
		return esc_url_raw( (string) apply_filters( 'catalog_doctor_privacy_policy_url', $url ) );
	}

	/**
	 * Terms of Service URL shown in consent and Settings.
	 *
	 * @since 0.2.2
	 * @return string
	 */
	public function terms_url() {
		if ( defined( 'CATALOG_DOCTOR_TERMS_URL' ) && CATALOG_DOCTOR_TERMS_URL ) {
			$url = (string) CATALOG_DOCTOR_TERMS_URL;
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_TERMS_URL;
		} else {
			$url = self::PRODUCTION_TERMS_URL;
		}

		/**
		 * Terms of Service URL.
		 *
		 * @since 0.2.2
		 * @param string $url Absolute URL.
		 */
		return esc_url_raw( (string) apply_filters( 'catalog_doctor_terms_url', $url ) );
	}

	/**
	 * Current WordPress environment type (local|development|staging|production).
	 *
	 * Define in wp-config.php before “That’s all, stop editing!”:
	 * `define( 'WP_ENVIRONMENT_TYPE', 'staging' );`
	 *
	 * @since 0.2.2
	 * @return string
	 */
	public static function environment_type() {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			return strtolower( (string) wp_get_environment_type() );
		}

		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE ) {
			return strtolower( (string) WP_ENVIRONMENT_TYPE );
		}

		$from_env = function_exists( 'getenv' ) ? getenv( 'WP_ENVIRONMENT_TYPE' ) : false;
		if ( is_string( $from_env ) && '' !== $from_env ) {
			return strtolower( $from_env );
		}

		return 'production';
	}

	/**
	 * Whether this WP environment should use Catalog Doctor staging hosts.
	 *
	 * Staging hosts: local, development, staging. Everything else → production.
	 *
	 * @since 0.2.2
	 * @return bool
	 */
	public static function environment_uses_staging_hosts() {
		$type = self::environment_type();

		/**
		 * Whether Catalog Doctor should resolve staging API/app/legal hosts.
		 *
		 * @since 0.2.2
		 * @param bool   $use_staging Whether to use staging hosts.
		 * @param string $type        Environment type.
		 */
		return (bool) apply_filters(
			'catalog_doctor_use_staging_hosts',
			in_array( $type, array( 'local', 'development', 'staging' ), true ),
			$type
		);
	}

	/**
	 * Whether drafts/pending/private products are included in cloud sync.
	 *
	 * @since 0.2.1
	 * @return bool
	 */
	public function sync_drafts_private() {
		return (bool) $this->get( 'sync_drafts_private', false );
	}

	/**
	 * Whether to use the mock SaaS client.
	 *
	 * @return bool
	 */
	public function is_mock_mode() {
		if ( ! class_exists( \CatalogDoctor\API\Mock_Client::class ) ) {
			return false;
		}

		if ( defined( 'CATALOG_DOCTOR_MOCK_API' ) ) {
			return (bool) CATALOG_DOCTOR_MOCK_API;
		}

		if ( defined( 'CATALOG_DOCTOR_API_BASE_URL' ) && CATALOG_DOCTOR_API_BASE_URL ) {
			return false;
		}

		if ( ! class_exists( '\CatalogDoctor\API\Mock_Client' ) ) {
			return false;
		}

		if ( ! $this->is_debug() ) {
			return false;
		}

		return (bool) $this->get( 'mock_mode', false );
	}

	/**
	 * Whether WP_DEBUG is enabled.
	 *
	 * @return bool
	 */
	public function is_debug() {
		return defined( 'WP_DEBUG' ) && WP_DEBUG;
	}

	/**
	 * Mock pairing completion is development-only.
	 *
	 * @return bool
	 */
	public function allows_mock_complete() {
		return $this->is_mock_mode() && $this->is_debug();
	}
}
