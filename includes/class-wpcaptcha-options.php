<?php
/**
 * WPCaptcha options repository, sanitization, and secret masking.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Options' ) ) {

	class WPCaptcha_Options {

		const OPTION_NAME = 'wpcaptcha_settings';

		/**
		 * Keys that hold sensitive credentials and must always be masked in outputs.
		 *
		 * @var array
		 */
		private static $secret_keys = array(
			'wordyeah_secret_key',
			'turnstile_secret_key',
			'recaptcha_secret_key',
		);

		/**
		 * Allowed primary captcha engines.
		 *
		 * @var array
		 */
		private static $allowed_engines = array(
			'wordyeah',
			'turnstile',
			'recaptcha',
		);

		/**
		 * Allowed fallback engines.
		 *
		 * @var array
		 */
		private static $allowed_fallbacks = array(
			'wordyeah',
			'none',
		);

		/**
		 * Allowed WordYeah PoW providers.
		 *
		 * @var array
		 */
		private static $allowed_providers = array(
			'altcha-sha256-v1',
			'cap-sha256-v1',
			'wordyeah-pow-v2',
		);

		/**
		 * Allowed WordYeah edge nodes.
		 *
		 * @var array
		 */
		private static $allowed_nodes = array(
			'cn',
			'global',
		);

		/**
		 * Allowed reCAPTCHA frontend/backend modes.
		 *
		 * @var array
		 */
		private static $allowed_recaptcha_modes = array(
			'v3',
			'v2',
		);

		/**
		 * Canonical form slug aliases mapping legacy/integration keys to admin form slugs.
		 *
		 * @var array
		 */
		private static $form_slug_aliases = array(
			'wp_login'        => 'login',
			'wp_register'     => 'register',
			'wp_lostpassword' => 'lostpassword',
			'wp_comments'     => 'comment',
			'wp_comment'      => 'comment',
			'comments'        => 'comment',
		);

		/**
		 * Normalize a form or integration slug to the canonical form key.
		 *
		 * @param string $slug Raw form or integration slug.
		 * @return string
		 */
		public static function normalize_form_slug( $slug ) {
			$clean = strtolower( self::clean_text( (string) $slug ) );
			if ( '' === $clean ) {
				return '';
			}
			return isset( self::$form_slug_aliases[ $clean ] ) ? self::$form_slug_aliases[ $clean ] : $clean;
		}

		/**
		 * Default plugin settings.
		 *
		 * @return array
		 */
		public static function get_defaults() {
			return array(
				'primary_engine'                    => 'wordyeah',
				'fallback_engine'                   => 'wordyeah',
				'wordyeah_site_key'                 => '',
				'wordyeah_secret_key'               => '',
				'wordyeah_provider'                 => 'wordyeah-pow-v2',
				'wordyeah_node'                     => 'cn',
				'wordyeah_endpoint'                 => 'https://captcha.wenpai.net/v1/public/challenge/issue',
				'wordyeah_issue_endpoint'           => 'https://captcha.wenpai.net/v1/public/challenge/issue',
				'wordyeah_fallback_endpoint'        => 'https://captcha.wuyan.org/v1/public/challenge/issue',
				'wordyeah_fallback_issue_endpoint'  => 'https://captcha.wuyan.org/v1/public/challenge/issue',
				'wordyeah_verify_endpoint'          => 'https://captcha.wenpai.net/v1/siteverify',
				'wordyeah_fallback_verify_endpoint' => 'https://captcha.wuyan.org/v1/siteverify',
				'wordyeah_widget_url'               => 'https://captcha.wenpai.net/v1/public/widget.js',
				'wordyeah_fallback_widget_url'      => 'https://captcha.wuyan.org/v1/public/widget.js',
				'turnstile_site_key'                => '',
				'turnstile_secret_key'              => '',
				'recaptcha_site_key'                => '',
				'recaptcha_secret_key'              => '',
				'recaptcha_mode'                    => 'v3',
				'recaptcha_use_cn_mirror'           => true,
				'recaptcha_min_score'               => 0.5,
				'client_timeout_ms'                 => 3500,
				'server_timeout_sec'                => 3,
				'fail_open_l1'                      => true,
				'circuit_breaker_threshold'         => 3,
				'circuit_breaker_cooldown_sec'      => 60,
				'enabled_forms'                     => array( 'login', 'register', 'lostpassword', 'comment' ),
				'cf7_auto_inject'                   => true,
				'keep_data_on_uninstall'            => false,
				'wpcy_passport_auto_issue'          => false,
			);
		}

		/**
		 * Retrieve all settings merged with defaults.
		 *
		 * @return array
		 */
		public function get_all() {
			$defaults = self::get_defaults();
			$stored   = function_exists( 'get_option' ) ? get_option( self::OPTION_NAME, array() ) : array();
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			if ( class_exists( 'WPCaptcha_Multisite_Store', false ) ) {
				return WPCaptcha_Multisite_Store::resolve_effective_settings( $stored );
			}

			return array_merge( $defaults, $stored );
		}

		/**
		 * Retrieve a single setting value.
		 *
		 * @param string $key     Setting key.
		 * @param mixed  $default Fallback value when key is missing.
		 * @return mixed
		 */
		public function get( $key, $default = null ) {
			$all = $this->get_all();
			if ( array_key_exists( $key, $all ) ) {
				return $all[ $key ];
			}

			return $default;
		}

		/**
		 * Sanitize and persist settings.
		 *
		 * @param array $raw Raw input settings.
		 * @return array Sanitized settings.
		 */
		public function update( array $raw ) {
			if ( isset( $raw['wordyeah_endpoint'] ) && ! isset( $raw['wordyeah_issue_endpoint'] ) ) {
				$raw['wordyeah_issue_endpoint'] = $raw['wordyeah_endpoint'];
			} elseif ( isset( $raw['wordyeah_issue_endpoint'] ) && ! isset( $raw['wordyeah_endpoint'] ) ) {
				$raw['wordyeah_endpoint'] = $raw['wordyeah_issue_endpoint'];
			}

			if ( isset( $raw['wordyeah_fallback_endpoint'] ) && ! isset( $raw['wordyeah_fallback_issue_endpoint'] ) ) {
				$raw['wordyeah_fallback_issue_endpoint'] = $raw['wordyeah_fallback_endpoint'];
			} elseif ( isset( $raw['wordyeah_fallback_issue_endpoint'] ) && ! isset( $raw['wordyeah_fallback_endpoint'] ) ) {
				$raw['wordyeah_fallback_endpoint'] = $raw['wordyeah_fallback_issue_endpoint'];
			}

			$stored_old = function_exists( 'get_option' ) ? get_option( self::OPTION_NAME, array() ) : array();
			$stored_old = is_array( $stored_old ) ? $stored_old : array();
			$current    = $this->get_all();
			$merged     = array_merge( $current, $raw );
			$sanitized  = self::sanitize( $merged );
			if ( ! self::is_wpcy_active() ) {
				$defaults                              = self::get_defaults();
				$sanitized['wpcy_passport_auto_issue'] = array_key_exists( 'wpcy_passport_auto_issue', $stored_old )
					? (bool) $stored_old['wpcy_passport_auto_issue']
					: (bool) $defaults['wpcy_passport_auto_issue'];
			}
			if ( class_exists( 'WPCaptcha_Multisite_Store', false ) ) {
				$sanitized = WPCaptcha_Multisite_Store::enforce_subsite_save( $sanitized, $stored_old );
			}

			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPTION_NAME, $sanitized );
			}

			return $this->get_all();
		}

		/**
		 * Sanitize settings array for safe storage.
		 *
		 * @param array $input Raw settings array.
		 * @return array
		 */
		public static function sanitize( array $input ) {
			$defaults = self::get_defaults();
			$out      = array();

			$primary = isset( $input['primary_engine'] ) ? (string) $input['primary_engine'] : $defaults['primary_engine'];
			$out['primary_engine'] = in_array( $primary, self::$allowed_engines, true ) ? $primary : $defaults['primary_engine'];

			$fallback = isset( $input['fallback_engine'] ) ? (string) $input['fallback_engine'] : $defaults['fallback_engine'];
			$out['fallback_engine'] = in_array( $fallback, self::$allowed_fallbacks, true ) ? $fallback : $defaults['fallback_engine'];

			$text_keys = array(
				'wordyeah_site_key',
				'wordyeah_secret_key',
				'turnstile_site_key',
				'turnstile_secret_key',
				'recaptcha_site_key',
				'recaptcha_secret_key',
			);
			foreach ( $text_keys as $key ) {
				$val         = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
				$out[ $key ] = self::clean_text( $val );
			}

			$url_keys = array(
				'wordyeah_endpoint',
				'wordyeah_issue_endpoint',
				'wordyeah_fallback_endpoint',
				'wordyeah_fallback_issue_endpoint',
				'wordyeah_verify_endpoint',
				'wordyeah_fallback_verify_endpoint',
				'wordyeah_widget_url',
				'wordyeah_fallback_widget_url',
			);
			foreach ( $url_keys as $key ) {
				$raw_url     = isset( $input[ $key ] ) ? (string) $input[ $key ] : $defaults[ $key ];
				$clean_url   = self::clean_url( $raw_url );
				$out[ $key ] = '' !== $clean_url ? $clean_url : $defaults[ $key ];
			}

			if ( ! isset( $input['wordyeah_issue_endpoint'] ) && isset( $input['wordyeah_endpoint'] ) ) {
				$out['wordyeah_issue_endpoint'] = $out['wordyeah_endpoint'];
			}
			if ( ! isset( $input['wordyeah_fallback_issue_endpoint'] ) && isset( $input['wordyeah_fallback_endpoint'] ) ) {
				$out['wordyeah_fallback_issue_endpoint'] = $out['wordyeah_fallback_endpoint'];
			}

			$provider = isset( $input['wordyeah_provider'] ) ? strtolower( self::clean_text( (string) $input['wordyeah_provider'] ) ) : $defaults['wordyeah_provider'];
			$out['wordyeah_provider'] = in_array( $provider, self::$allowed_providers, true ) ? $provider : $defaults['wordyeah_provider'];

			$node = isset( $input['wordyeah_node'] ) ? strtolower( self::clean_text( (string) $input['wordyeah_node'] ) ) : $defaults['wordyeah_node'];
			$out['wordyeah_node'] = in_array( $node, self::$allowed_nodes, true ) ? $node : $defaults['wordyeah_node'];

			$rc_mode = isset( $input['recaptcha_mode'] ) ? strtolower( self::clean_text( (string) $input['recaptcha_mode'] ) ) : $defaults['recaptcha_mode'];
			$out['recaptcha_mode'] = in_array( $rc_mode, self::$allowed_recaptcha_modes, true ) ? $rc_mode : $defaults['recaptcha_mode'];

			$out['recaptcha_use_cn_mirror'] = isset( $input['recaptcha_use_cn_mirror'] )
				? (bool) $input['recaptcha_use_cn_mirror']
				: $defaults['recaptcha_use_cn_mirror'];

			$score = isset( $input['recaptcha_min_score'] ) ? (float) $input['recaptcha_min_score'] : $defaults['recaptcha_min_score'];
			$out['recaptcha_min_score'] = max( 0.0, min( 1.0, $score ) );

			$client_ms = isset( $input['client_timeout_ms'] ) ? (int) $input['client_timeout_ms'] : $defaults['client_timeout_ms'];
			$out['client_timeout_ms'] = max( 1000, min( 15000, $client_ms ) );

			$server_sec = isset( $input['server_timeout_sec'] ) ? (int) $input['server_timeout_sec'] : $defaults['server_timeout_sec'];
			$out['server_timeout_sec'] = max( 1, min( 10, $server_sec ) );

			$out['fail_open_l1'] = isset( $input['fail_open_l1'] )
				? (bool) $input['fail_open_l1']
				: $defaults['fail_open_l1'];

			$threshold = isset( $input['circuit_breaker_threshold'] ) ? (int) $input['circuit_breaker_threshold'] : $defaults['circuit_breaker_threshold'];
			$out['circuit_breaker_threshold'] = max( 1, min( 10, $threshold ) );

			$cooldown = isset( $input['circuit_breaker_cooldown_sec'] ) ? (int) $input['circuit_breaker_cooldown_sec'] : $defaults['circuit_breaker_cooldown_sec'];
			$out['circuit_breaker_cooldown_sec'] = max( 10, min( 600, $cooldown ) );

			if ( isset( $input['enabled_forms'] ) && is_array( $input['enabled_forms'] ) ) {
				$forms = $input['enabled_forms'];
			} elseif ( isset( $input['integrations'] ) && is_array( $input['integrations'] ) ) {
				$forms = array();
				$list  = $input['integrations'];
				if ( array_values( $list ) === $list ) {
					$forms = $list;
				} else {
					foreach ( $list as $k => $v ) {
						if ( ! empty( $v ) ) {
							$forms[] = (string) $k;
						}
					}
				}
			} else {
				$forms = $defaults['enabled_forms'];
			}

			$clean_forms = array();
			foreach ( $forms as $form ) {
				$slug = self::normalize_form_slug( (string) $form );
				if ( '' !== $slug ) {
					$clean_forms[] = $slug;
				}
			}
			$out['enabled_forms'] = array_values( array_unique( $clean_forms ) );

			$out['cf7_auto_inject'] = isset( $input['cf7_auto_inject'] )
				? (bool) $input['cf7_auto_inject']
				: $defaults['cf7_auto_inject'];

			$out['keep_data_on_uninstall'] = isset( $input['keep_data_on_uninstall'] )
				? (bool) $input['keep_data_on_uninstall']
				: $defaults['keep_data_on_uninstall'];

			$out['wpcy_passport_auto_issue'] = isset( $input['wpcy_passport_auto_issue'] )
				? (bool) $input['wpcy_passport_auto_issue']
				: $defaults['wpcy_passport_auto_issue'];

			return $out;
		}

		/**
		 * Check whether WP-China-Yes is active for S2 unlock gate server-side guards.
		 *
		 * @return bool
		 */
		public static function is_wpcy_active() {
			if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' ) ) {
				return (bool) Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' );
			}
			$active = false;
			if ( function_exists( 'apply_filters' ) ) {
				$active = (bool) apply_filters( 'wenpai_is_wp-china-yes_active', $active, 'wp-china-yes', array() );
				$active = (bool) apply_filters( 'wenpai_is_wp_china_yes_active', $active, 'wp-china-yes', array() );
			}
			return $active;
		}

		/**
		 * Mask a secret string so raw credentials are never leaked in CLI, REST, or Abilities.
		 *
		 * @param string $secret Raw secret string.
		 * @return string Masked secret representation.
		 */
		public static function mask_secret( $secret ) {
			$secret = (string) $secret;
			$len    = strlen( $secret );
			if ( 0 === $len ) {
				return '';
			}
			if ( $len <= 8 ) {
				return '****';
			}

			return substr( $secret, 0, 3 ) . str_repeat( '*', 6 ) . substr( $secret, -2 );
		}

		/**
		 * Return a redacted settings snapshot safe for REST, Abilities, and WP-CLI output.
		 *
		 * @return array
		 */
		public function get_public_snapshot() {
			$all = $this->get_all();
			foreach ( self::$secret_keys as $secret_key ) {
				$raw                            = isset( $all[ $secret_key ] ) ? (string) $all[ $secret_key ] : '';
				$all[ $secret_key ]             = self::mask_secret( $raw );
				$all[ $secret_key . '_is_set' ] = '' !== $raw;
			}

			return $all;
		}

		/**
		 * Return list of secret option keys.
		 *
		 * @return array
		 */
		public static function get_secret_keys() {
			return self::$secret_keys;
		}

		/**
		 * Sanitize plain text safely in both WP and standalone CLI contexts.
		 *
		 * @param string $value Raw string.
		 * @return string
		 */
		private static function clean_text( $value ) {
			if ( function_exists( 'sanitize_text_field' ) ) {
				return sanitize_text_field( $value );
			}

			return trim( strip_tags( $value ) );
		}

		/**
		 * Sanitize URL safely in both WP and standalone CLI contexts.
		 *
		 * @param string $url Raw URL.
		 * @return string
		 */
		private static function clean_url( $url ) {
			$url = trim( $url );
			if ( '' === $url ) {
				return '';
			}
			if ( function_exists( 'esc_url_raw' ) ) {
				return esc_url_raw( $url );
			}

			$filtered = filter_var( $url, FILTER_VALIDATE_URL );
			return false !== $filtered ? (string) $filtered : '';
		}
	}
}
