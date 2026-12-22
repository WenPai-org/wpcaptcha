<?php
/**
 * Standard Demo-Data Fixture Pack for WPCaptcha (DEMO-STD-2026-21).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Demo_Fixtures', false ) ) {

	final class WPCaptcha_Demo_Fixtures {

		const BACKUP_OPTION  = '_wpcaptcha_demo_backup';
		const STATE_OPTION   = '_wpcaptcha_demo_state';
		const STATS_OPTION   = '_wpcaptcha_demo_stats';
		const ALLOWED_STATES = array( 'empty', 'demo', 'error', 'multisite' );
		const MISSING_MARKER = '__wpcaptcha_demo_missing__';

		/** @var bool */
		private static $restoring = false;

		public static function is_restoring() {
			return self::$restoring;
		}

		public static function check_environment_guard( $allow_prod = false ) {
			$env = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local';
			if ( 'production' === $env && ! $allow_prod ) {
				return new \WP_Error(
					'wpcaptcha_demo_prod_blocked',
					'当前站点环境为 production，禁止直接写入演示数据；如确需执行，请显式传入 --allow-prod。'
				);
			}
			return true;
		}

		public static function seed( $state = 'demo', $allow_prod = false ) {
			$guard = self::check_environment_guard( (bool) $allow_prod );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
				return $guard;
			}

			$clean_state = strtolower( trim( (string) $state ) );
			if ( ! in_array( $clean_state, self::ALLOWED_STATES, true ) ) {
				return new \WP_Error(
					'wpcaptcha_demo_invalid_state',
					'无效的演示状态，支持：' . implode( ', ', self::ALLOWED_STATES )
				);
			}

			self::ensure_backup_snapshot( 'multisite' === $clean_state );

			$fixture = WPCaptcha_Demo_Catalog::fixture_for_state( $clean_state );
			update_option( WPCaptcha_Options::OPTION_NAME, $fixture['settings'] );
			update_option( 'wpcaptcha_daily_stats', $fixture['daily_stats'], false );
			update_option( 'wpcaptcha_failopen_count', (int) $fixture['failopen_count'], false );
			update_option( WPCaptcha_Telemetry::OPT_IN_OPTION, 0, false );

			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( 'wpcaptcha_cb_wordyeah' );
				delete_transient( 'wpcaptcha_cb_turnstile' );
				delete_transient( 'wpcaptcha_cb_recaptcha' );
			}
			if ( ! empty( $fixture['circuit_open'] ) && function_exists( 'set_transient' ) ) {
				set_transient(
					'wpcaptcha_cb_wordyeah',
					array(
						'consecutive_failures' => 3,
						'opened_at'            => time(),
						'open_until'           => time() + 60,
						'last_error'           => 'demo_simulated_timeout',
					),
					60
				);
			}

			if ( 'multisite' === $clean_state ) {
				self::apply_multisite_fixture( $fixture );
			}

			update_option( self::STATE_OPTION, array( 'state' => $clean_state, 'seeded_at' => gmdate( 'c' ) ), false );
			update_option( self::STATS_OPTION, array( 'circuit_open' => ! empty( $fixture['circuit_open'] ) ), false );

			return self::status();
		}

		public static function reset( $allow_prod = false ) {
			$guard = self::check_environment_guard( (bool) $allow_prod );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
				return $guard;
			}

			$backup          = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
			self::$restoring = true;
			try {
				if ( is_array( $backup ) ) {
					if ( isset( $backup['network'] ) && is_array( $backup['network'] ) && function_exists( 'update_site_option' ) ) {
						self::restore_option_map( $backup['network'], true );
					}
					if ( isset( $backup['site'] ) && is_array( $backup['site'] ) ) {
						self::restore_option_map( $backup['site'], false );
					}
					if ( isset( $backup['blog_2'] ) && is_array( $backup['blog_2'] ) && self::has_blog( 2 ) ) {
						switch_to_blog( 2 );
						try {
							self::restore_option_map( $backup['blog_2'], false );
						} finally {
							restore_current_blog();
						}
					}
				}
			} finally {
				self::$restoring = false;
			}

			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( 'wpcaptcha_cb_wordyeah' );
			}

			$demo_keys = array( self::BACKUP_OPTION, self::STATE_OPTION, self::STATS_OPTION );
			foreach ( $demo_keys as $dk ) {
				delete_option( $dk );
			}
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					foreach ( $demo_keys as $dk ) {
						delete_option( $dk );
					}
				} finally {
					restore_current_blog();
				}
			}

			WPCaptcha_Multisite_Store::reset_for_tests();
			return self::status();
		}

		public static function status() {
			$meta     = get_option( self::STATE_OPTION, self::MISSING_MARKER );
			$backup   = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
			$has_meta = is_array( $meta ) && ! empty( $meta['state'] );
			$env      = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local';

			return array(
				'active'       => $has_meta,
				'state'        => $has_meta ? (string) $meta['state'] : 'none',
				'has_backup'   => is_array( $backup ),
				'environment'  => $env,
				'is_multisite' => function_exists( 'is_multisite' ) && is_multisite(),
				'seeded_at'    => ( $has_meta && isset( $meta['seeded_at'] ) ) ? (string) $meta['seeded_at'] : '',
			);
		}

		private static function ensure_backup_snapshot( $include_network ) {
			if ( is_array( get_option( self::BACKUP_OPTION, self::MISSING_MARKER ) ) ) {
				return;
			}
			$snapshot = array(
				'captured_at' => gmdate( 'c' ),
				'site'        => self::capture_option_map( WPCaptcha_Demo_Catalog::tracked_site_options(), false ),
			);
			$is_ms = function_exists( 'is_multisite' ) && is_multisite();
			if ( ( $is_ms || $include_network ) && function_exists( 'get_site_option' ) ) {
				$snapshot['network'] = self::capture_option_map( WPCaptcha_Demo_Catalog::tracked_network_options(), true );
			}
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					$snapshot['blog_2'] = self::capture_option_map( WPCaptcha_Demo_Catalog::tracked_site_options(), false );
				} finally {
					restore_current_blog();
				}
			}
			update_option( self::BACKUP_OPTION, $snapshot, false );
		}

		private static function capture_option_map( array $keys, $is_network ) {
			$map = array();
			foreach ( $keys as $key ) {
				$val         = $is_network ? get_site_option( $key, self::MISSING_MARKER ) : get_option( $key, self::MISSING_MARKER );
				$map[ $key ] = array(
					'exists' => self::MISSING_MARKER !== $val,
					'value'  => self::MISSING_MARKER !== $val ? $val : null,
				);
			}
			return $map;
		}

		private static function restore_option_map( array $map, $is_network ) {
			foreach ( $map as $key => $entry ) {
				if ( ! empty( $entry['exists'] ) ) {
					$is_network ? update_site_option( $key, $entry['value'] ) : update_option( $key, $entry['value'] );
				} elseif ( $is_network && function_exists( 'delete_site_option' ) ) {
					delete_site_option( $key );
				} else {
					delete_option( $key );
				}
			}
		}

		private static function apply_multisite_fixture( array $fixture ) {
			$net    = isset( $fixture['network'] ) && is_array( $fixture['network'] ) ? $fixture['network'] : array();
			$locked = isset( $fixture['locked'] ) && is_array( $fixture['locked'] ) ? $fixture['locked'] : array();
			if ( function_exists( 'update_site_option' ) ) {
				update_site_option( WPCaptcha_Multisite_Store::NETWORK_ENABLE_OPTION, 1 );
				update_site_option( 'wenpai_core_hide_subsite_menu_wpcaptcha', false );
				$net['_network_locked'] = $locked;
				update_site_option( WPCaptcha_Multisite_Store::STORE_OPTION, $net );
			}
			$override = isset( $fixture['blog_2_override'] ) && is_array( $fixture['blog_2_override'] ) ? $fixture['blog_2_override'] : array();
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					update_option( WPCaptcha_Options::OPTION_NAME, $override );
					update_option( WPCaptcha_Multisite_Store::STORE_OPTION, $override, false );
				} finally {
					restore_current_blog();
				}
			}
		}

		private static function has_blog( $blog_id ) {
			return function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site' )
				&& function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) && (bool) get_site( (int) $blog_id );
		}
	}
}
