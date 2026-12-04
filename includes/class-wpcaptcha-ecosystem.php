<?php
/**
 * WenPai ecosystem integration: site binding, offline-safe entitlement, and sibling detection.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Ecosystem' ) ) {

	class WPCaptcha_Ecosystem {

		const SITE_BINDING_OPTION      = 'wenpai_site_binding';
		const ENTITLEMENT_TRANSIENT    = 'wpcaptcha_license_entitlement';
		const ENTITLEMENT_CACHE_OPTION = 'wpcaptcha_license_entitlement_cache';
		const FRESH_TTL_SECONDS        = 3600;
		const OFFLINE_GRACE_SECONDS    = 259200; // 72 hours.

		/**
		 * Read shared wp-china-yes site binding metadata (redacted, no secrets).
		 *
		 * @return array
		 */
		public function get_site_binding() {
			$raw = function_exists( 'get_option' ) ? get_option( self::SITE_BINDING_OPTION, array() ) : array();
			if ( ! is_array( $raw ) ) {
				$raw = array();
			}

			$site_id     = isset( $raw['site_id'] ) ? (string) $raw['site_id'] : '';
			$bound       = '' !== $site_id || ! empty( $raw['bound'] );
			$white_label = ! empty( $raw['white_label'] );
			$brand_name  = isset( $raw['brand_name'] ) ? (string) $raw['brand_name'] : '';

			return array(
				'bound'       => $bound,
				'site_id'     => $site_id,
				'white_label' => $white_label,
				'brand_name'  => $brand_name,
			);
		}

		/**
		 * Check whether white-label mode is enabled via site binding or filter.
		 *
		 * @return bool
		 */
		public function is_white_labeled() {
			$binding = $this->get_site_binding();
			$enabled = (bool) $binding['white_label'];

			if ( function_exists( 'apply_filters' ) ) {
				$enabled = (bool) apply_filters( 'wpcaptcha_white_label', $enabled, $binding );
			}

			return $enabled;
		}

		/**
		 * Return license.wenpai.net compatible entitlement state.
		 * Never blocks core captcha protection when offline or unlicensed.
		 *
		 * @return array
		 */
		public function get_entitlement() {
			$allowed_tiers = array( 'free', 'pro', 'agency' );

			if ( function_exists( 'wenpai_has_entitlement' ) ) {
				$shared = wenpai_has_entitlement( 'wpcaptcha' );
				if ( is_string( $shared ) && in_array( $shared, $allowed_tiers, true ) ) {
					return array(
						'tier'         => $shared,
						'status'       => 'active',
						'source'       => 'wenpai_shared',
						'offline_safe' => true,
					);
				}
				if ( true === $shared ) {
					return array(
						'tier'         => 'pro',
						'status'       => 'active',
						'source'       => 'wenpai_shared',
						'offline_safe' => true,
					);
				}
			}

			$fresh = function_exists( 'get_transient' ) ? get_transient( self::ENTITLEMENT_TRANSIENT ) : false;
			if ( is_array( $fresh ) && ! empty( $fresh['tier'] ) ) {
				$tier = in_array( $fresh['tier'], $allowed_tiers, true ) ? $fresh['tier'] : 'free';
				return array(
					'tier'         => $tier,
					'status'       => 'active',
					'source'       => 'transient_cache',
					'offline_safe' => true,
				);
			}

			$cached = function_exists( 'get_option' ) ? get_option( self::ENTITLEMENT_CACHE_OPTION, array() ) : array();
			if ( is_array( $cached ) && ! empty( $cached['tier'] ) && ! empty( $cached['checked_at'] ) ) {
				$age = time() - (int) $cached['checked_at'];
				if ( $age >= 0 && $age <= self::OFFLINE_GRACE_SECONDS ) {
					$tier = in_array( $cached['tier'], $allowed_tiers, true ) ? $cached['tier'] : 'free';
					return array(
						'tier'         => $tier,
						'status'       => 'grace',
						'source'       => 'offline_grace_cache',
						'offline_safe' => true,
					);
				}
			}

			return array(
				'tier'         => 'free',
				'status'       => 'free',
				'source'       => 'default',
				'offline_safe' => true,
			);
		}

		/**
		 * Persist a verified entitlement snapshot for 1h fresh + 72h offline grace caching.
		 *
		 * @param string $tier Tier slug: free, pro, or agency.
		 * @return array
		 */
		public function cache_entitlement( $tier ) {
			$allowed_tiers = array( 'free', 'pro', 'agency' );
			$tier          = in_array( $tier, $allowed_tiers, true ) ? $tier : 'free';
			$record        = array(
				'tier'       => $tier,
				'checked_at' => time(),
			);

			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::ENTITLEMENT_TRANSIENT, $record, self::FRESH_TTL_SECONDS );
			}
			if ( function_exists( 'update_option' ) ) {
				update_option( self::ENTITLEMENT_CACHE_OPTION, $record );
			}

			return $record;
		}

		/**
		 * Detect sibling wordyeah-captcha plugin without causing class collisions.
		 *
		 * @return array
		 */
		public function detect_sibling_wordyeah() {
			$active = false;

			if ( defined( 'WORDYEAH_CAPTCHA_VERSION' ) || class_exists( 'WordYeah_Captcha', false ) ) {
				$active = true;
			} elseif ( function_exists( 'get_option' ) ) {
				$plugins = get_option( 'active_plugins', array() );
				if ( is_array( $plugins ) ) {
					foreach ( $plugins as $plugin_file ) {
						if ( false !== strpos( (string) $plugin_file, 'wordyeah-captcha' ) ) {
							$active = true;
							break;
						}
					}
				}
			}

			return array(
				'active' => $active,
				'notice' => $active
					? 'Detected sibling wordyeah-captcha plugin active; WPCaptcha runs in non-colliding mode.'
					: '',
			);
		}

		/**
		 * Aggregated ecosystem status summary (safe for CLI, REST, and Abilities).
		 *
		 * @return array
		 */
		public function get_status_summary() {
			return array(
				'site_binding'   => $this->get_site_binding(),
				'white_labeled'  => $this->is_white_labeled(),
				'entitlement'    => $this->get_entitlement(),
				'sibling_plugin' => $this->detect_sibling_wordyeah(),
			);
		}
	}
}
