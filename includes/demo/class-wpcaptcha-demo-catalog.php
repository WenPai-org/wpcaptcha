<?php
/**
 * Synthetic zero-PII, zero-credential fixture catalog for WPCaptcha (DEMO-STD-2026-21).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Demo_Catalog', false ) ) {

	final class WPCaptcha_Demo_Catalog {

		public static function tracked_site_options() {
			return array(
				WPCaptcha_Options::OPTION_NAME,
				'wpcaptcha_daily_stats',
				'wpcaptcha_failopen_count',
				WPCaptcha_Multisite_Store::STORE_OPTION,
				WPCaptcha_Telemetry::OPT_IN_OPTION,
				'wenpai_eco_services_wpcaptcha',
			);
		}

		public static function tracked_network_options() {
			return array(
				WPCaptcha_Multisite_Store::NETWORK_ENABLE_OPTION,
				WPCaptcha_Multisite_Store::STORE_OPTION,
				'wenpai_core_hide_subsite_menu_wpcaptcha',
			);
		}

		public static function fixture_for_state( $state ) {
			$base  = WPCaptcha_Options::get_defaults();
			$today = gmdate( 'Y-m-d' );

			if ( 'empty' === $state ) {
				return array(
					'settings'       => $base,
					'daily_stats'    => array(),
					'failopen_count' => 0,
					'circuit_open'   => false,
				);
			}

			$demo_settings = array_merge( $base, array(
				'primary_engine'            => 'wordyeah',
				'fallback_engine'           => 'wordyeah',
				'wordyeah_site_key'         => 'wpcap_site_demo_placeholder',
				'wordyeah_secret_key'       => 'wpcap_secret_demo_placeholder',
				'fail_open_l1'              => true,
				'circuit_breaker_threshold' => 3,
				'enabled_forms'             => array( 'login', 'register', 'lostpassword', 'comment', 'woocommerce' ),
			) );

			if ( 'error' === $state ) {
				return array(
					'settings'       => $demo_settings,
					'daily_stats'    => array(
						$today => array(
							'verified'           => 842,
							'blocked'            => 129,
							'fallback_triggered' => 18,
							'failopen_passed'    => 9,
						),
					),
					'failopen_count' => 9,
					'circuit_open'   => true,
				);
			}

			if ( 'multisite' === $state ) {
				return array(
					'settings'        => array_merge( $base, array(
						'wordyeah_site_key'   => '',
						'wordyeah_secret_key' => '',
					) ),
					'network'         => $demo_settings,
					'locked'          => array( 'primary_engine', 'wordyeah_site_key', 'wordyeah_secret_key', 'fail_open_l1' ),
					'blog_2_override' => array(
						'enabled_forms' => array( 'login', 'comment' ),
					),
					'daily_stats'     => array(
						$today => array(
							'verified'           => 2460,
							'blocked'            => 312,
							'fallback_triggered' => 7,
							'failopen_passed'    => 0,
						),
					),
					'failopen_count'  => 0,
					'circuit_open'    => false,
				);
			}

			return array(
				'settings'       => $demo_settings,
				'daily_stats'    => array(
					$today => array(
						'verified'           => 1580,
						'blocked'            => 246,
						'fallback_triggered' => 5,
						'failopen_passed'    => 0,
					),
				),
				'failopen_count' => 0,
				'circuit_open'   => false,
			);
		}
	}
}
