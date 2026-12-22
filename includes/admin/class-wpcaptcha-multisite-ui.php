<?php
/**
 * Multisite M1 Network Admin workbench & provenance UI helpers for WPCaptcha (MULTISITE-STD-2026-20).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Multisite_UI', false ) ) {

	final class WPCaptcha_Multisite_UI {

		const NETWORK_SLUG = 'wpcaptcha-network';
		const SAVE_ACTION  = 'wpcaptcha_save_network';

		/** @var WPCaptcha_Ecosystem|null */
		private $ecosystem;

		public function __construct( $ecosystem = null ) {
			$this->ecosystem = $ecosystem instanceof WPCaptcha_Ecosystem ? $ecosystem : new WPCaptcha_Ecosystem();
		}

		public function init() {
			if ( ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'network_admin_menu', array( $this, 'register_network_menu' ) );
			add_action( 'network_admin_edit_' . self::SAVE_ACTION, array( $this, 'handle_network_save' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_network_assets' ) );
		}

		public function register_network_menu() {
			$display = $this->ecosystem->get_display();
			if ( function_exists( 'add_submenu_page' ) ) {
				add_submenu_page(
					'settings.php',
					$display['brand'],
					$display['menu_label'],
					'manage_network_options',
					self::NETWORK_SLUG,
					array( $this, 'render_network_page' )
				);
			}
		}

		public function enqueue_network_assets() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
			$page = isset( $_GET['page'] ) ? sanitize_key( (string) $_GET['page'] ) : '';
			if ( self::NETWORK_SLUG !== $page ) {
				return;
			}
			self::ensure_kit_loaded();
			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue( array( 'full' => true, 'body' => 'wpcaptcha-admin' ) );
			}
		}

		private static function ensure_kit_loaded() {
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) && defined( 'WPCAPTCHA_DIR' ) && is_readable( WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/php/load.php' ) ) {
				require_once WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/php/load.php';
			}
		}

		public static function network_settings_url( array $args = array() ) {
			$query = array_merge( array( 'page' => self::NETWORK_SLUG ), $args );
			if ( function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
				return (string) add_query_arg( $query, network_admin_url( 'settings.php' ) );
			}
			return 'settings.php?' . http_build_query( $query );
		}

		public static function lock_catalog() {
			return array(
				'primary_engine'            => array( 'label' => '主验证引擎', 'meta' => '引擎路由' ),
				'fallback_engine'           => array( 'label' => '客户端超时自动兜底', 'meta' => '引擎路由' ),
				'wordyeah_site_key'         => array( 'label' => '无言 Sitekey', 'meta' => '无言凭证' ),
				'wordyeah_secret_key'       => array( 'label' => '无言 Secret', 'meta' => '无言凭证' ),
				'fail_open_l1'              => array( 'label' => 'L1 Fail-Open 应急放行', 'meta' => '灾备防锁死' ),
				'circuit_breaker_threshold' => array( 'label' => '服务端熔断阈值', 'meta' => '灾备防锁死' ),
				'recaptcha_use_cn_mirror'   => array( 'label' => 'recaptcha.net 国内镜像', 'meta' => '第三方引擎' ),
				'enabled_forms'             => array( 'label' => '表单防护范围', 'meta' => '表单入口' ),
			);
		}

		public static function field_provenance( $key ) {
			$key    = (string) $key;
			$consts = WPCaptcha_Multisite_Store::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return 'constant';
			}
			if ( WPCaptcha_Multisite_Store::is_key_locked( $key ) ) {
				return 'network_locked';
			}
			$local = function_exists( 'get_option' ) ? get_option( WPCaptcha_Options::OPTION_NAME, array() ) : array();
			if ( is_array( $local ) && array_key_exists( $key, $local ) ) {
				$net = WPCaptcha_Multisite_Store::read_network_values();
				if ( ! array_key_exists( $key, $net ) || wp_json_encode( $local[ $key ] ) !== wp_json_encode( $net[ $key ] ) ) {
					return 'site_override';
				}
			}
			return 'network_default';
		}

		public static function provenance_summary( array $keys = array() ) {
			$target = ! empty( $keys ) ? $keys : array_keys( self::lock_catalog() );
			$counts = array( 'locked' => 0, 'inherited' => 0, 'overridden' => 0 );
			foreach ( $target as $k ) {
				$src = self::field_provenance( (string) $k );
				if ( 'constant' === $src || 'network_locked' === $src ) {
					++$counts['locked'];
				} elseif ( 'site_override' === $src ) {
					++$counts['overridden'];
				} else {
					++$counts['inherited'];
				}
			}
			return $counts;
		}

		public static function render_scope_banner( $is_network, array $keys = array() ) {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			self::ensure_kit_loaded();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
				return;
			}
			if ( $is_network ) {
				Wenpai_Admin_UI::multisite_scope_banner( array( 'scope' => 'network' ) );
				return;
			}
			$summary = self::provenance_summary( $keys );
			Wenpai_Admin_UI::multisite_scope_banner( array(
				'scope'           => 'site',
				'locked_count'    => $summary['locked'],
				'inherited_count' => $summary['inherited'],
				'network_url'     => self::network_settings_url(),
			) );
		}

		public static function provenance_badge_html( $key ) {
			if ( '' === (string) $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return '';
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return '';
			}
			self::ensure_kit_loaded();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'field_provenance_badge_html' ) ) {
				return '';
			}
			$source = self::field_provenance( (string) $key );
			$labels = array(
				'constant'        => '由 wp-config.php 锁定',
				'network_locked'  => '全网锁定',
				'network_default' => '继承全网',
				'site_override'   => '子站自定义',
			);
			return Wenpai_Admin_UI::field_provenance_badge_html( $source, array(
				'label'     => isset( $labels[ $source ] ) ? $labels[ $source ] : '',
				'field_key' => (string) $key,
			) );
		}

		public static function network_lock_toggle_html( $key, $disabled = false ) {
			self::ensure_kit_loaded();
			if ( '' === (string) $key || ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'network_lock_toggle_html' ) ) {
				return '';
			}
			$locked = in_array( (string) $key, WPCaptcha_Multisite_Store::get_locked_keys(), true );
			return Wenpai_Admin_UI::network_lock_toggle_html(
				(string) $key,
				$locked,
				'_wenpai_locked_keys[]',
				array( 'disabled' => (bool) $disabled )
			);
		}

		public function render_network_page() {
			if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_network_options' ) ) {
				return;
			}
			self::ensure_kit_loaded();
			$display     = $this->ecosystem->get_display();
			$net         = WPCaptcha_Multisite_Store::read_network_values();
			$net_enabled = WPCaptcha_Multisite_Store::is_network_enabled();
			$action_url  = function_exists( 'network_admin_url' )
				? network_admin_url( 'edit.php?action=' . self::SAVE_ACTION )
				: 'edit.php?action=' . self::SAVE_ACTION;

			$shell = array(
				'slug'           => 'wpcaptcha',
				'name'           => $display['brand'] . ' · 文派多站点',
				'row_icon_style' => 'bare',
				'current'        => 'network',
				'version'        => $display['plugin_name'] . ' ' . ( defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.2' ),
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'doc_url'        => $display['docs_url'],
				'doc_label'      => '使用文档',
				'feedback_url'   => $display['feedback_url'],
				'feedback_label' => '反馈',
				'tabs'           => array(
					array( 'id' => 'network', 'label' => '多站点默认与锁定', 'url' => self::network_settings_url() ),
				),
			);

			Wenpai_Admin_Shell::open( $shell );
			Wenpai_Admin_Shell::page_head( '文派多站点网络配置', '统一配置全网默认验证引擎、灾备策略与子站字段锁定规则。' );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query flag.
			if ( ! empty( $_GET['updated'] ) ) {
				Wenpai_Admin_UI::notice( array( 'level' => 'ok', 'text' => '文派多站点网络配置已保存。' ) );
			}

			echo '<div class="wenpai-stack">';
			self::render_scope_banner( true );

			echo '<form method="post" action="' . esc_url( $action_url ) . '" id="wpcaptcha-network-form" class="wenpai-stack">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( self::SAVE_ACTION );
			}

			Wenpai_Admin_UI::card_open( array( 'title' => '网络策略与子站菜单可见性', 'icon' => 'layers' ) );
			echo Wenpai_Admin_UI::row_html( array(
				'icon'         => 'shield-check',
				'icon_style'   => 'bare',
				'title'        => '启用文派多站点默认配置',
				'desc'         => '开启后，各子站默认继承下方人机验证引擎与防锁死策略。',
				'control_html' => '<input type="hidden" name="wpcaptcha_network_enabled" value="0" />'
					. '<input type="checkbox" id="wpcaptcha_network_enabled" name="wpcaptcha_network_enabled" value="1"' . checked( $net_enabled, true, false ) . ' />',
			) );
			if ( method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
				Wenpai_Admin_UI::network_hide_subsite_menu_row( array(
					'checked' => WPCaptcha_Multisite_Store::is_subsite_menu_hidden(),
				) );
			}
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open( array( 'title' => '全网默认引擎与字段锁定', 'icon' => 'server' ) );
			echo Wenpai_Admin_UI::row_html( array(
				'title'        => '主验证引擎',
				'control_html' => Wenpai_Admin_UI::seg_radio_html( array(
					'name'  => 'wpcaptcha_net[primary_engine]',
					'value' => (string) $net['primary_engine'],
					'label' => '主验证引擎',
					'items' => array(
						'wordyeah'  => '无言验证',
						'turnstile' => 'Cloudflare Turnstile',
						'recaptcha' => 'Google reCAPTCHA.net',
					),
				) ) . ' ' . self::network_lock_toggle_html( 'primary_engine' ),
			) );
			echo Wenpai_Admin_UI::row_html( array(
				'title'        => '无言 Sitekey',
				'control_html' => '<input type="text" name="wpcaptcha_net[wordyeah_site_key]" value="' . esc_attr( (string) $net['wordyeah_site_key'] ) . '" autocomplete="off" /> '
					. self::network_lock_toggle_html( 'wordyeah_site_key' ),
			) );
			echo Wenpai_Admin_UI::row_html( array(
				'title'        => '无言 Secret（留空保持不变）',
				'control_html' => '<input type="password" name="wpcaptcha_net[wordyeah_secret_key]" value="" autocomplete="new-password" /> '
					. self::network_lock_toggle_html( 'wordyeah_secret_key' ),
			) );
			echo Wenpai_Admin_UI::row_html( array(
				'title'        => 'L1 Fail-Open 应急放行',
				'control_html' => '<input type="hidden" name="wpcaptcha_net[fail_open_l1]" value="0" />'
					. '<input type="checkbox" name="wpcaptcha_net[fail_open_l1]" value="1"' . checked( ! empty( $net['fail_open_l1'] ), true, false ) . ' /> '
					. self::network_lock_toggle_html( 'fail_open_l1' ),
			) );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::savebar( array( 'message' => '有未保存的文派多站点策略更改', 'submit_label' => '保存网络设置' ) );
			echo '</form></div>';
			Wenpai_Admin_Shell::close( $shell );
		}

		public function handle_network_save() {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( '权限不足。' );
				}
				return;
			}
			if ( function_exists( 'check_admin_referer' ) ) {
				check_admin_referer( self::SAVE_ACTION );
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_network_values().
			$raw     = isset( $_POST['wpcaptcha_net'] ) && is_array( $_POST['wpcaptcha_net'] ) ? $_POST['wpcaptcha_net'] : array();
			$enabled = isset( $_POST['wpcaptcha_network_enabled'] ) && '1' === (string) $_POST['wpcaptcha_network_enabled'];
			WPCaptcha_Multisite_Store::save_network_values( $raw, $enabled );

			$locked = isset( $_POST['_wenpai_locked_keys'] ) && is_array( $_POST['_wenpai_locked_keys'] )
				? array_map( 'sanitize_key', $_POST['_wenpai_locked_keys'] )
				: array();
			WPCaptcha_Multisite_Store::set_locked_keys( $locked );

			$hide_menu = isset( $_POST['_wenpai_hide_subsite_menu'] ) && '1' === (string) $_POST['_wenpai_hide_subsite_menu'];
			WPCaptcha_Multisite_Store::set_subsite_menu_hidden( $hide_menu );

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( self::network_settings_url( array( 'updated' => 'true' ) ) );
			}
			if ( ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
				exit;
			}
		}
	}
}
