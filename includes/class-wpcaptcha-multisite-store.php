<?php
/**
 * Multisite M1 store bridge for WPCaptcha (MULTISITE-STD-2026-20).
 *
 * Bridges WenPai\PluginCore\Storage\MultisiteOptionStore (MODE_NETWORK_DEFAULT_SITE_OVERRIDE)
 * with WPCaptcha_Options (wpcaptcha_settings) while keeping 100% single-site compatibility.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Multisite_Store', false ) ) {

	final class WPCaptcha_Multisite_Store {

		const STORE_OPTION          = 'wpcaptcha_ms_store';
		const NETWORK_ENABLE_OPTION = 'wpcaptcha_network_enabled';

		/** @var \WenPai\PluginCore\Storage\MultisiteOptionStore|null */
		private static $store = null;

		/** @var bool */
		private static $hooks_registered = false;

		/** @var bool */
		private static $cleanup_registered = false;

		public static function init() {
			if ( ! self::$hooks_registered && function_exists( 'add_filter' ) ) {
				add_filter( 'pre_update_option_' . WPCaptcha_Options::OPTION_NAME, array( __CLASS__, 'enforce_subsite_save' ), 10, 2 );
				self::$hooks_registered = true;
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				self::register_cleanup_hook();
			}
		}

		public static function constant_map() {
			return array(
				'primary_engine'       => 'WPCAPTCHA_PRIMARY_ENGINE',
				'fallback_engine'      => 'WPCAPTCHA_FALLBACK_ENGINE',
				'wordyeah_site_key'    => 'WPCAPTCHA_WORDYEAH_SITE_KEY',
				'wordyeah_secret_key'  => 'WPCAPTCHA_WORDYEAH_SECRET_KEY',
				'turnstile_site_key'   => 'WPCAPTCHA_TURNSTILE_SITE_KEY',
				'turnstile_secret_key' => 'WPCAPTCHA_TURNSTILE_SECRET_KEY',
				'recaptcha_site_key'   => 'WPCAPTCHA_RECAPTCHA_SITE_KEY',
				'recaptcha_secret_key' => 'WPCAPTCHA_RECAPTCHA_SECRET_KEY',
			);
		}

		public static function store( $fresh = false ) {
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
				$loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
				if ( is_readable( $loader ) ) {
					require_once $loader;
				}
				if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
					wenpai_plugin_core_boot();
				}
			}
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
				return null;
			}
			if ( $fresh || null === self::$store ) {
				self::$store = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
					'wpcaptcha',
					self::STORE_OPTION,
					\WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
					array(
						'defaults'      => WPCaptcha_Options::get_defaults(),
						'constant_map'  => self::constant_map(),
						'autoload'      => false,
						'lock_meta_key' => '_network_locked',
					)
				);
			}
			return self::$store;
		}

		public static function reset_for_tests() {
			self::$store              = null;
			self::$hooks_registered   = false;
			self::$cleanup_registered = false;
		}

		public static function register_cleanup_hook() {
			if ( self::$cleanup_registered ) {
				return;
			}
			$store = self::store();
			if ( null !== $store ) {
				$store->register_site_delete_cleanup( array( __CLASS__, 'cleanup_deleted_site_extras' ) );
				self::$cleanup_registered = true;
			}
		}

		public static function cleanup_deleted_site_extras( $blog_id ) {
			$blog_id = (int) $blog_id;
			if ( $blog_id <= 0 ) {
				return;
			}
			$keys = array(
				WPCaptcha_Options::OPTION_NAME,
				'wpcaptcha_daily_stats',
				'wpcaptcha_failopen_count',
				'wpcaptcha_l1_signing_secret',
				'wpcaptcha_license_entitlement_cache',
				self::STORE_OPTION,
				'wpcaptcha_telemetry_opt_in',
				'wenpai_eco_services_wpcaptcha',
				'_wpcaptcha_demo_backup',
				'_wpcaptcha_demo_state',
				'_wpcaptcha_demo_stats',
			);
			if ( class_exists( '\WenPai\PluginCore\Storage\OptionMergeHelper' ) ) {
				\WenPai\PluginCore\Storage\OptionMergeHelper::delete_site_options_for_blog( $blog_id, $keys );
			} elseif ( function_exists( 'delete_blog_option' ) ) {
				foreach ( $keys as $k ) {
					delete_blog_option( $blog_id, $k );
				}
			}
		}

		public static function is_network_enabled() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
				return false;
			}
			$flag = get_site_option( self::NETWORK_ENABLE_OPTION, null );
			if ( null !== $flag ) {
				return (bool) $flag && '0' !== (string) $flag;
			}
			$store = self::store();
			$raw   = null !== $store ? $store->read_raw( true ) : array();
			return ! empty( $raw );
		}

		public static function is_subsite_menu_hidden() {
			$store = self::store();
			if ( null !== $store ) {
				return $store->is_subsite_menu_hidden();
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
				return false;
			}
			return (bool) get_site_option( 'wenpai_core_hide_subsite_menu_wpcaptcha', false );
		}

		public static function should_hide_subsite_menu() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			$store = self::store();
			return null !== $store && $store->should_hide_subsite_menu();
		}

		public static function set_subsite_menu_hidden( $hidden ) {
			$store = self::store();
			if ( null !== $store ) {
				return $store->set_subsite_menu_hidden( (bool) $hidden );
			}
			return false;
		}

		public static function get_locked_keys() {
			if ( ! self::is_network_enabled() ) {
				return array();
			}
			$all_keys = array_keys( WPCaptcha_Options::get_defaults() );
			$store    = self::store();
			$net_raw  = null !== $store ? $store->read_raw( true ) : array();
			if ( isset( $net_raw['_network_locked'] ) && is_array( $net_raw['_network_locked'] ) ) {
				if ( in_array( '*', $net_raw['_network_locked'], true ) ) {
					return $all_keys;
				}
				return array_values( array_intersect( $all_keys, array_map( 'strval', $net_raw['_network_locked'] ) ) );
			}
			return array();
		}

		public static function set_locked_keys( array $keys ) {
			$all_keys = array_keys( WPCaptcha_Options::get_defaults() );
			$clean    = array_values( array_unique( array_intersect( $all_keys, array_map( 'strval', $keys ) ) ) );
			$store    = self::store();
			if ( null !== $store ) {
				return $store->set_network_locked_keys( $clean );
			}
			return false;
		}

		public static function is_key_locked( $key ) {
			$consts = self::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return true;
			}
			return in_array( (string) $key, self::get_locked_keys(), true );
		}

		public static function read_network_values() {
			$defaults = WPCaptcha_Options::get_defaults();
			$store    = self::store();
			$raw      = null !== $store ? $store->read_raw( true ) : array();
			unset( $raw['_network_locked'] );
			return array_merge( $defaults, array_intersect_key( $raw, $defaults ) );
		}

		public static function save_network_values( array $raw, $enabled = true ) {
			if ( function_exists( 'update_site_option' ) ) {
				update_site_option( self::NETWORK_ENABLE_OPTION, $enabled ? 1 : 0 );
			}
			$current = self::read_network_values();
			foreach ( WPCaptcha_Options::get_secret_keys() as $sk ) {
				if ( ! isset( $raw[ $sk ] ) || '' === trim( (string) $raw[ $sk ] ) ) {
					$raw[ $sk ] = isset( $current[ $sk ] ) ? $current[ $sk ] : '';
				}
			}
			$sanitized = WPCaptcha_Options::sanitize( array_merge( $current, $raw ) );
			$store     = self::store();
			if ( null !== $store ) {
				return $store->save( $sanitized, true );
			}
			return false;
		}

		public static function resolve_effective_settings( array $local_stored ) {
			$defaults = WPCaptcha_Options::get_defaults();
			$out      = array_merge( $defaults, $local_stored );

			if ( self::is_network_enabled() ) {
				$store   = self::store();
				$net_raw = null !== $store ? $store->read_raw( true ) : array();
				unset( $net_raw['_network_locked'] );
				$net_vals = array_intersect_key( $net_raw, $defaults );
				$locked   = self::get_locked_keys();

				$out = array_merge( $defaults, $net_vals );
				foreach ( $local_stored as $k => $v ) {
					if ( ! array_key_exists( $k, $defaults ) || in_array( (string) $k, $locked, true ) ) {
						continue;
					}
					$out[ $k ] = $v;
				}
			}

			foreach ( self::constant_map() as $opt_k => $const_name ) {
				if ( defined( $const_name ) ) {
					$out[ $opt_k ] = constant( $const_name );
				}
			}

			return $out;
		}

		public static function enforce_subsite_save( $new_value, $old_value ) {
			if ( class_exists( 'WPCaptcha_Demo_Fixtures', false ) && WPCaptcha_Demo_Fixtures::is_restoring() ) {
				return $new_value;
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return $new_value;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return $new_value;
			}
			if ( ! is_array( $new_value ) ) {
				return $new_value;
			}
			$old_arr = is_array( $old_value ) ? $old_value : array();
			$net_raw = self::is_network_enabled() && null !== self::store() ? self::store()->read_raw( true ) : array();
			foreach ( array_keys( $new_value ) as $k ) {
				$k_str = (string) $k;
				if ( self::is_key_locked( $k_str ) ) {
					if ( array_key_exists( $k_str, $old_arr ) ) {
						$new_value[ $k_str ] = $old_arr[ $k_str ];
					} elseif ( array_key_exists( $k_str, $net_raw ) ) {
						$new_value[ $k_str ] = $net_raw[ $k_str ];
					} else {
						unset( $new_value[ $k_str ] );
					}
				}
			}
			$store = self::store();
			if ( null !== $store ) {
				$mirror = array_diff_key( $new_value, array_flip( WPCaptcha_Options::get_secret_keys() ) );
				$store->save( $mirror, false );
			}
			return $new_value;
		}
	}
}
