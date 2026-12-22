<?php
/**
 * D-54 Help Page opt-in zero-PII UsageBeacon & SuiteRegistrar controller for WPCaptcha.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Telemetry', false ) ) {

	final class WPCaptcha_Telemetry {

		const OPT_IN_OPTION = 'wpcaptcha_telemetry_opt_in';
		const POST_ACTION   = 'wpcaptcha_save_telemetry';
		const NONCE_ACTION  = 'wpcaptcha_telemetry_opt_in';
		const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';
		const CRON_HOOK     = 'wenpai_core_usage_beacon_wpcaptcha';

		/** @var bool */
		private static $initialized = false;

		public static function init() {
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'handle_post_save' ) );
			self::$initialized = true;
		}

		public static function reset_for_tests() {
			self::$initialized = false;
		}

		public static function is_opted_in() {
			$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
			if ( is_bool( $val ) ) {
				return $val;
			}
			if ( is_int( $val ) ) {
				return 1 === $val;
			}
			if ( is_string( $val ) ) {
				return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
			}
			return false;
		}

		public static function set_opt_in( $enabled ) {
			$on = (bool) $enabled;
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPT_IN_OPTION, $on ? 1 : 0, false );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' ) ) {
				( new \WenPai\PluginCore\Ecosystem\EcoServiceGuard( 'wpcaptcha', array( \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID ) ) )
					->set_service_enabled( \WenPai\PluginCore\Telemetry\UsageBeacon::SERVICE_ID, $on );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpcaptcha' );
				if ( null !== $beacon ) {
					$beacon->register_cron();
				}
			}
			return true;
		}

		public static function register_suite( $ecosystem = null ) {
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
				if ( is_readable( $loader ) ) {
					require_once $loader;
				}
			}
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				return false;
			}

			\WenPai\PluginCore\Ecosystem\SuiteRegistrar::register( array(
				'slug'              => 'wpcaptcha',
				'name'              => '文派验证码',
				'plugin_name'       => 'WPCaptcha',
				'version'           => defined( 'WPCAPTCHA_VERSION' ) ? (string) WPCAPTCHA_VERSION : '1.0.2',
				'homepage_url'      => 'https://wpcy.com/captcha',
				'docs_url'          => 'https://wpcy.com/document',
				'support_url'       => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpcaptcha',
				'multisite_profile' => 'M1',
				'store'             => class_exists( 'WPCaptcha_Multisite_Store', false ) ? WPCaptcha_Multisite_Store::store() : null,
				'diagnostics'       => array( __CLASS__, 'diagnostics_payload' ),
				'status'            => array( __CLASS__, 'suite_status_payload' ),
				'telemetry'         => self::beacon_spec(),
			) );

			if ( $ecosystem instanceof WPCaptcha_Ecosystem && function_exists( 'add_filter' ) ) {
				$merge_diag = static function ( $entries ) use ( $ecosystem ) {
					$entries = is_array( $entries ) ? $entries : array();
					$ms_meta = isset( $entries['wpcaptcha']['multisite'] ) ? $entries['wpcaptcha']['multisite'] : null;
					$entries = $ecosystem->filter_site_diagnostics( $entries );
					if ( null !== $ms_meta && isset( $entries['wpcaptcha'] ) && is_array( $entries['wpcaptcha'] ) ) {
						$entries['wpcaptcha']['multisite'] = $ms_meta;
					}
					return $entries;
				};
				add_filter( 'wenpai_site_diagnostics', $merge_diag, 15, 1 );
				add_filter( 'wenpai_admin_ui_site_diagnostics', $merge_diag, 15, 1 );
				add_filter( 'wpcy_service_status', array( $ecosystem, 'filter_service_status' ), 15, 2 );
			}

			return true;
		}

		public static function beacon_spec() {
			return array(
				'endpoint'          => self::ENDPOINT_URL,
				'opt_in_option'     => self::OPT_IN_OPTION,
				'features_callback' => array( __CLASS__, 'enabled_features' ),
			);
		}

		public static function enabled_features() {
			$opts     = ( new WPCaptcha_Options() )->get_all();
			$features = array(
				'engine_' . sanitize_key( (string) $opts['primary_engine'] ),
			);
			if ( 'wordyeah' === (string) $opts['fallback_engine'] ) {
				$features[] = 'client_fallback';
			}
			if ( ! empty( $opts['fail_open_l1'] ) ) {
				$features[] = 'fail_open_l1';
			}
			if ( ! empty( $opts['recaptcha_use_cn_mirror'] ) ) {
				$features[] = 'recaptcha_cn_mirror';
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$features[] = 'multisite_m1';
			}
			return $features;
		}

		public static function diagnostics_payload() {
			$opts    = ( new WPCaptcha_Options() )->get_all();
			$primary = (string) $opts['primary_engine'];
			$has_key = '' !== trim( (string) ( $opts[ $primary . '_site_key' ] ?? '' ) );
			return array(
				'version' => defined( 'WPCAPTCHA_VERSION' ) ? (string) WPCAPTCHA_VERSION : '1.0.2',
				'health'  => $has_key ? 'ok' : 'warn',
				'summary' => sprintf( '主引擎 %s · %s', $primary, $has_key ? '已配置' : '待配置' ),
				'details' => array(
					'primary_engine' => $primary,
					'fail_open_l1'   => ! empty( $opts['fail_open_l1'] ),
				),
			);
		}

		public static function suite_status_payload() {
			$diag = self::diagnostics_payload();
			return array(
				'status'       => 'ok' === $diag['health'] ? 'ok' : 'warn',
				'summary'      => (string) $diag['summary'],
				'action_label' => '引擎与灾备',
				'action_url'   => function_exists( 'admin_url' ) ? admin_url( 'options-general.php?page=wpcaptcha&tab=engines' ) : '',
			);
		}

		public static function help_page_config( array $display, $is_network = false ) {
			unset( $is_network );
			$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';
			return array(
				'enabled'        => self::is_opted_in(),
				'option_name'    => self::OPT_IN_OPTION,
				'action_url'     => $action_url,
				'ajax_action'    => self::POST_ACTION,
				'nonce'          => $nonce,
				'nonce_name'     => '_wpnonce',
				'endpoint_label' => 'updates.wenpai.net',
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'hide_links'     => ! empty( $display['hide_links'] ),
			);
		}

		public static function handle_post_save() {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( '权限不足。' );
				}
				return;
			}
			if ( function_exists( 'check_admin_referer' ) ) {
				check_admin_referer( self::NONCE_ACTION );
			}
			$raw     = isset( $_POST[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( (string) $_POST[ self::OPT_IN_OPTION ] ) : '0';
			$enabled = in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'on' ), true );
			self::set_opt_in( $enabled );

			$target = class_exists( 'Wenpai_Admin_Menu', false )
				? (string) Wenpai_Admin_Menu::url( 'wpcaptcha', array( 'tab' => 'help', 'settings-updated' => 'true' ) )
				: ( function_exists( 'admin_url' ) ? admin_url( 'options-general.php?page=wpcaptcha&tab=help' ) : 'options-general.php?page=wpcaptcha&tab=help' );
			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target );
			}
			if ( ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
				exit;
			}
		}
	}
}
