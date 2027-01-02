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
			$deps = array();
			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue( array( 'full' => true, 'body' => 'wpcaptcha-admin' ) );
				$deps[] = Wenpai_Admin_Loader::STYLE_HANDLE;
			}
			if ( function_exists( 'wp_register_style' ) && function_exists( 'wp_enqueue_style' ) && defined( 'WPCAPTCHA_URL' ) ) {
				$ver = defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.2';
				wp_register_style( 'wpcaptcha-admin', WPCAPTCHA_URL . 'assets/css/wpcaptcha-admin.css', $deps, $ver );
				wp_enqueue_style( 'wpcaptcha-admin' );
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
				'primary_engine'            => array( 'label' => '默认验证服务', 'meta' => '服务路由' ),
				'fallback_engine'           => array( 'label' => '客户端超时自动兜底', 'meta' => '服务路由' ),
				'wordyeah_site_key'         => array( 'label' => '无言站点公钥', 'meta' => '无言凭证' ),
				'wordyeah_secret_key'       => array( 'label' => '无言服务端密钥', 'meta' => '无言凭证' ),
				'fail_open_l1'              => array( 'label' => '应急放行保护', 'meta' => '灾备防锁死' ),
				'circuit_breaker_enabled'   => array( 'label' => '服务端熔断保护', 'meta' => '灾备防锁死' ),
				'circuit_breaker_threshold' => array( 'label' => '服务端熔断阈值', 'meta' => '灾备防锁死' ),
				'recaptcha_use_cn_mirror'   => array( 'label' => 'recaptcha.net 国内镜像', 'meta' => '第三方服务' ),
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

		private static function switch_html( $id, $name, $checked ) {
			if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
				return Wenpai_Admin_Settings::switch_html( array(
					'id'      => $id,
					'name'    => $name,
					'checked' => (bool) $checked,
					'on'      => '已开启',
					'off'     => '已关闭',
				) );
			}
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />'
				. '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $checked, true, false ) . ' />';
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
				'name'           => $display['brand'],
				'mark_html'      => class_exists( 'WPCaptcha_Admin', false ) ? WPCaptcha_Admin::brand_mark_svg() : '',
				'row_icon_style' => 'bare',
				'current'        => 'network',
				'version'        => $display['plugin_name'] . ' ' . ( defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.2' ),
				'whitelabel'     => ! empty( $display['whitelabel'] ),
				'doc_url'        => $display['docs_url'],
				'doc_label'      => '使用文档',
				'feedback_url'   => $display['feedback_url'],
				'feedback_label' => '反馈',
				'tabs'           => array(
					array( 'id' => 'network', 'label' => '全网配置', 'url' => self::network_settings_url() ),
				),
			);

			Wenpai_Admin_Shell::open( $shell );
			Wenpai_Admin_Shell::page_head( '文派多站点配置', '统一配置全网默认服务、灾备策略与字段锁定。' );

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

			Wenpai_Admin_UI::card_open( array( 'title' => '网络策略与子站菜单可见性', 'icon' => 'settings' ) );
			echo Wenpai_Admin_UI::row_html( array(
				'icon'         => 'shield-check',
				'icon_style'   => 'bare',
				'title'        => '启用文派多站点默认配置',
				'desc'         => '开启后，各子站默认继承下方人机验证服务与防锁死策略。',
				'control_html' => self::switch_html( 'wpcaptcha_network_enabled', 'wpcaptcha_network_enabled', $net_enabled ),
			) );
			if ( method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
				Wenpai_Admin_UI::network_hide_subsite_menu_row( array(
					'checked' => WPCaptcha_Multisite_Store::is_subsite_menu_hidden(),
				) );
			}
			Wenpai_Admin_UI::card_close();

			$has_secret      = ! empty( $net['wordyeah_secret_key'] );
			$fallback_on     = 'wordyeah' === (string) $net['fallback_engine'];
			$cb_enabled      = ! array_key_exists( 'circuit_breaker_enabled', $net ) || ! empty( $net['circuit_breaker_enabled'] );
			$cb_threshold    = isset( $net['circuit_breaker_threshold'] ) ? max( 1, min( 10, (int) $net['circuit_breaker_threshold'] ) ) : 3;
			$cn_mirror_on    = ! empty( $net['recaptcha_use_cn_mirror'] );
			$enabled_forms   = isset( $net['enabled_forms'] ) && is_array( $net['enabled_forms'] ) ? $net['enabled_forms'] : array();
			$form_labels     = array(
				'login'        => '登录表单',
				'register'     => '用户注册',
				'lostpassword' => '找回密码',
				'comment'      => '文章评论',
				'woocommerce'  => 'WooCommerce',
				'cf7'          => 'Contact Form 7',
				'wpforms'      => 'WPForms',
				'elementor'    => 'Elementor Pro',
			);

			Wenpai_Admin_UI::card_open( array( 'title' => '全网默认服务与字段锁定', 'icon' => 'server' ) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '默认验证服务',
				'control_html' => Wenpai_Admin_UI::seg_radio_html( array(
					'name'  => 'wpcaptcha_net[primary_engine]',
					'value' => (string) $net['primary_engine'],
					'label' => '默认验证服务',
					'items' => array(
						'wordyeah'  => '无言验证',
						'turnstile' => 'Cloudflare Turnstile',
						'recaptcha' => 'Google reCAPTCHA.net',
					),
				) ) . ' ' . self::network_lock_toggle_html( 'primary_engine' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '客户端超时自动兜底',
				'control_html' => self::switch_html( 'wpcaptcha-net-fallback', 'wpcaptcha_net[fallback_engine]', $fallback_on )
					. ' ' . self::network_lock_toggle_html( 'fallback_engine' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '无言站点公钥',
				'for'          => 'wpcaptcha-net-wy-sitekey',
				'control_html' => '<input type="text" id="wpcaptcha-net-wy-sitekey" name="wpcaptcha_net[wordyeah_site_key]" value="' . esc_attr( (string) $net['wordyeah_site_key'] ) . '" placeholder="wy_site_..." autocomplete="off" /> '
					. self::network_lock_toggle_html( 'wordyeah_site_key' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '无言服务端密钥',
				'for'          => 'wpcaptcha-net-wy-secret',
				'desc'         => '留空保持已保存的密钥不变。',
				'control_html' => Wenpai_Admin_UI::secret_input_html( array(
					'id'          => 'wpcaptcha-net-wy-secret',
					'name'        => 'wpcaptcha_net[wordyeah_secret_key]',
					'saved'       => $has_secret,
					'placeholder' => $has_secret ? '已保存，留空保持不变' : '请输入密钥',
				) ) . ' ' . self::network_lock_toggle_html( 'wordyeah_secret_key' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '应急放行保护',
				'control_html' => self::switch_html( 'wpcaptcha-net-failopen', 'wpcaptcha_net[fail_open_l1]', ! empty( $net['fail_open_l1'] ) )
					. ' ' . self::network_lock_toggle_html( 'fail_open_l1' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '服务端熔断保护',
				'control_html' => self::switch_html( 'wpcaptcha-net-cb-enabled', 'wpcaptcha_net[circuit_breaker_enabled]', $cb_enabled )
					. ' ' . self::network_lock_toggle_html( 'circuit_breaker_enabled' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '服务端熔断阈值',
				'for'          => 'wpcaptcha-net-cb-threshold',
				'desc'         => '连续失败次数达到阈值后进入熔断冷却（范围 1 至 10 次，默认 3 次）。',
				'control_html' => '<input type="number" id="wpcaptcha-net-cb-threshold" name="wpcaptcha_net[circuit_breaker_threshold]" min="1" max="10" value="' . esc_attr( (string) $cb_threshold ) . '" /> '
					. self::network_lock_toggle_html( 'circuit_breaker_threshold' ),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => 'recaptcha.net 国内镜像',
				'control_html' => self::switch_html( 'wpcaptcha-net-rc-mirror', 'wpcaptcha_net[recaptcha_use_cn_mirror]', $cn_mirror_on )
					. ' ' . self::network_lock_toggle_html( 'recaptcha_use_cn_mirror' ),
			) );

			$forms_html = '<input type="hidden" name="wpcaptcha_net[_forms_present]" value="1" /><div class="wpcaptcha-network-forms">';
			foreach ( $form_labels as $fslug => $flabel ) {
				$forms_html .= '<label><input type="checkbox" name="wpcaptcha_net[enabled_forms][]" value="' . esc_attr( $fslug ) . '"' . checked( in_array( $fslug, $enabled_forms, true ), true, false ) . ' /><span>' . esc_html( $flabel ) . '</span></label>';
			}
			$forms_html .= '</div>';
			Wenpai_Admin_UI::field_row( array(
				'label'        => '默认防护表单',
				'control_html' => $forms_html . ' ' . self::network_lock_toggle_html( 'enabled_forms' ),
			) );
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::savebar( array( 'message' => '有未保存的文派多站点策略更改', 'submit_label' => '保存设置' ) );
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
			$raw = isset( $_POST['wpcaptcha_net'] ) && is_array( $_POST['wpcaptcha_net'] ) ? $_POST['wpcaptcha_net'] : array();
			if ( array_key_exists( 'fallback_engine', $raw ) ) {
				$fv                     = (string) $raw['fallback_engine'];
				$raw['fallback_engine'] = in_array( $fv, array( '1', 'true', 'yes', 'wordyeah' ), true ) ? 'wordyeah' : 'none';
			}
			if ( array_key_exists( 'fail_open_l1', $raw ) ) {
				$raw['fail_open_l1'] = ! empty( $raw['fail_open_l1'] ) && '0' !== (string) $raw['fail_open_l1'];
			}
			if ( array_key_exists( 'circuit_breaker_enabled', $raw ) ) {
				$raw['circuit_breaker_enabled'] = ! empty( $raw['circuit_breaker_enabled'] ) && '0' !== (string) $raw['circuit_breaker_enabled'];
			}
			if ( array_key_exists( 'recaptcha_use_cn_mirror', $raw ) ) {
				$raw['recaptcha_use_cn_mirror'] = ! empty( $raw['recaptcha_use_cn_mirror'] ) && '0' !== (string) $raw['recaptcha_use_cn_mirror'];
			}
			if ( ! empty( $raw['_forms_present'] ) ) {
				$raw['enabled_forms'] = isset( $raw['enabled_forms'] ) && is_array( $raw['enabled_forms'] ) ? $raw['enabled_forms'] : array();
				unset( $raw['_forms_present'] );
			}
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
