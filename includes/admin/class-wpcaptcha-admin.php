<?php
/**
 * WPCaptcha Tier A production admin workbench (Variant A: 4-tab layout).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin' ) ) {

	class WPCaptcha_Admin {

		const PAGE_SLUG               = 'wpcaptcha';
		const CAPABILITY              = 'manage_options';
		const PROBE_TRANSIENT         = 'wpcaptcha_admin_probe_result';
		const NOTICE_TRANSIENT_PREFIX = 'wpcaptcha_admin_notice_';

		/** @var WPCaptcha_Options */
		private $options;
		/** @var WPCaptcha_Engine_Manager */
		private $engine_manager;
		/** @var WPCaptcha_Ecosystem */
		private $ecosystem;
		/** @var bool */
		private $initialized = false;

		public function __construct( WPCaptcha_Options $options, WPCaptcha_Engine_Manager $engine_manager, WPCaptcha_Ecosystem $ecosystem ) {
			$this->options        = $options;
			$this->engine_manager = $engine_manager;
			$this->ecosystem      = $ecosystem;
		}

		public function init() {
			if ( $this->initialized ) {
				return;
			}
			$this->initialized = true;
			if ( function_exists( 'add_action' ) ) {
				add_action( 'admin_menu', array( $this, 'register_menu' ) );
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
				add_action( 'admin_init', array( $this, 'handle_post_actions' ) );
				add_action( 'admin_notices', array( $this, 'render_setup_admin_notice' ) );
			}
			if (
				defined( 'WPCAPTCHA_FILE' )
				&& class_exists( 'Wenpai_Admin_Shell', false )
				&& method_exists( 'Wenpai_Admin_Shell', 'register_plugin_links' )
			) {
				Wenpai_Admin_Shell::register_plugin_links(
					WPCAPTCHA_FILE,
					array(
						'slug'         => self::PAGE_SLUG,
						'menu_slug'    => self::PAGE_SLUG,
						'homepage_url' => WPCaptcha_Ecosystem::DEFAULT_HOMEPAGE_URL,
						'docs_url'     => WPCaptcha_Ecosystem::DEFAULT_DOCS_URL,
						'support_url'  => WPCaptcha_Ecosystem::DEFAULT_FEEDBACK_URL,
						'capability'   => self::CAPABILITY,
					)
				);
			}
		}

		public function get_options() { return $this->options; }
		public function get_engine_manager() { return $this->engine_manager; }
		public function get_ecosystem() { return $this->ecosystem; }

		/**
		 * Show a calm admin-only warning banner when credentials are missing or login bypass constant is active.
		 *
		 * @return void
		 */
		public function render_setup_admin_notice() {
			if ( function_exists( 'current_user_can' ) && ! current_user_can( self::CAPABILITY ) ) {
				return;
			}
			if ( $this->is_plugin_admin_screen() ) {
				return;
			}
			$display = $this->ecosystem->get_display();
			$brand   = (string) $display['brand'];
			if ( WPCaptcha_Engine_Manager::is_login_disabled_by_constant() ) {
				echo '<div class="notice notice-warning"><p>'
					. esc_html( $brand . '：当前已通过 wp-config.php 中的 WPCAPTCHA_DISABLE_LOGIN 常量临时跳过登录验证，排查恢复后请及时移除。' )
					. '</p></div>';
				return;
			}
			if ( ! $this->engine_manager->is_active_engine_configured() ) {
				$url = $this->get_tab_url( 'engines' );
				echo '<div class="notice notice-warning"><p>'
					. esc_html( $brand . '尚未配置站点公钥与服务端密钥。为防止锁定登录入口，前台表单验证已自动放行，请打开「验证服务」完成配置。' )
					. ' <a href="' . esc_url( $url ) . '">' . esc_html( '配置验证服务' ) . '</a></p></div>';
				return;
			}
			if ( function_exists( 'get_transient' ) && is_array( get_transient( WPCaptcha_Engine_Manager::CONFIG_ERROR_TRANSIENT ) ) ) {
				$url = $this->get_tab_url( 'engines' );
				echo '<div class="notice notice-error"><p>'
					. esc_html( $brand . '检测到验证服务服务端密钥校验失败。为防止锁定后台登录，登录入口已自动启用应急放行，请打开「验证服务」核对服务端密钥并执行节点探测。' )
					. ' <a href="' . esc_url( $url ) . '">' . esc_html( '核对密钥配置' ) . '</a></p></div>';
			}
		}

		public function register_menu() {
			if ( class_exists( 'WPCaptcha_Multisite_Store', false ) && WPCaptcha_Multisite_Store::should_hide_subsite_menu() ) {
				return false;
			}
			$display = $this->ecosystem->get_display();
			$args    = array(
				'slug'       => self::PAGE_SLUG,
				'label'      => $display['menu_label'],
				'title'      => $display['brand'],
				'capability' => self::CAPABILITY,
				'render'     => array( $this, 'render_page' ),
			);
			if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
				return Wenpai_Admin_Menu::register( $args );
			}
			return function_exists( 'add_options_page' )
				? add_options_page( $args['title'], $args['label'], $args['capability'], $args['slug'], $args['render'] )
				: false;
		}

		/**
		 * Check whether the current admin screen belongs to WPCaptcha,
		 * supporting standalone (settings_page_wpcaptcha / toplevel_page_wpcaptcha)
		 * and WPCY suite-grouped (<parent>_page_wpcaptcha) hook suffixes.
		 *
		 * @param string $hook_suffix WordPress admin hook suffix.
		 * @return bool
		 */
		public function is_plugin_admin_screen( $hook_suffix = '' ) {
			$hook_suffix   = (string) $hook_suffix;
			$suffix_needle = '_page_' . self::PAGE_SLUG;

			if ( '' !== $hook_suffix ) {
				if ( class_exists( 'Wenpai_Admin_Menu', false ) && Wenpai_Admin_Menu::hook( self::PAGE_SLUG ) === $hook_suffix ) {
					return true;
				}
				if (
					self::PAGE_SLUG === $hook_suffix
					|| substr( $hook_suffix, -strlen( $suffix_needle ) ) === $suffix_needle
				) {
					return true;
				}
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
			if ( isset( $_GET['page'] ) && self::PAGE_SLUG === self::clean_key( $_GET['page'] ) ) {
				return true;
			}

			if ( function_exists( 'get_current_screen' ) ) {
				$screen = get_current_screen();
				if ( is_object( $screen ) && ! empty( $screen->id ) ) {
					$screen_id = (string) $screen->id;
					if (
						self::PAGE_SLUG === $screen_id
						|| substr( $screen_id, -strlen( $suffix_needle ) ) === $suffix_needle
					) {
						return true;
					}
				}
			}

			return false;
		}

		public function enqueue_assets( $hook_suffix = '' ) {
			if ( ! $this->is_plugin_admin_screen( $hook_suffix ) ) {
				return;
			}
			$style_deps = array();
			if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
				Wenpai_Admin_Loader::enqueue(
					array(
						'full' => true,
						'body' => 'wpcaptcha-admin',
					)
				);
				$style_deps[] = Wenpai_Admin_Loader::STYLE_HANDLE;
			}
			if ( function_exists( 'wp_register_style' ) && function_exists( 'wp_enqueue_style' ) && defined( 'WPCAPTCHA_URL' ) ) {
				$ver = defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.2';
				wp_register_style( 'wpcaptcha-admin', WPCAPTCHA_URL . 'assets/css/wpcaptcha-admin.css', $style_deps, $ver );
				wp_enqueue_style( 'wpcaptcha-admin' );
			}
		}

		public function get_tabs() {
			$ico = static function ( $name ) {
				return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
			};
			return array(
				array( 'id' => 'overview', 'label' => '概览', 'url' => $this->get_tab_url( 'overview' ), 'icon_html' => $ico( 'overview' ) ),
				array( 'id' => 'engines', 'label' => '验证服务', 'url' => $this->get_tab_url( 'engines' ), 'icon_html' => $ico( 'server' ) ),
				array( 'id' => 'forms', 'label' => '表单防护', 'url' => $this->get_tab_url( 'forms' ), 'icon_html' => $ico( 'shield-check' ) ),
				array( 'id' => 'tools', 'label' => '诊断日志', 'url' => $this->get_tab_url( 'tools' ), 'icon_html' => $ico( 'tools' ) ),
			);
		}

		public function get_tab_url( $tab ) {
			$tab = $this->normalize_tab( $tab );
			if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
				return Wenpai_Admin_Menu::url( self::PAGE_SLUG, array( 'tab' => $tab ) );
			}
			$base = function_exists( 'admin_url' ) ? admin_url( 'options-general.php' ) : 'options-general.php';
			return $base . '?page=' . self::PAGE_SLUG . '&tab=' . $tab;
		}

		public function get_current_tab( $explicit_tab = '' ) {
			if ( '' !== $explicit_tab ) {
				return $this->normalize_tab( $explicit_tab );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab routing.
			return $this->normalize_tab( isset( $_GET['tab'] ) ? (string) $_GET['tab'] : 'overview' );
		}

		public static function brand_mark_svg() {
			return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
				. '<path d="M12 3 5 6v6c0 4.5 3 7.8 7 9 4-1.2 7-4.5 7-9V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg>';
		}

		public static function confirm_attrs_array( $text, array $args = array() ) {
			$out = array( 'data-wenpai-confirm' => (string) $text );
			if ( ! empty( $args['title'] ) ) { $out['data-wenpai-confirm-title'] = (string) $args['title']; }
			if ( ! isset( $args['danger'] ) || $args['danger'] ) { $out['data-wenpai-confirm-danger'] = '1'; }
			if ( ! empty( $args['ok_label'] ) ) { $out['data-wenpai-confirm-ok'] = (string) $args['ok_label']; }
			return $out;
		}

		public function render_page( $explicit_tab = '' ) {
			if ( ( function_exists( 'current_user_can' ) && ! current_user_can( self::CAPABILITY ) )
				|| ! class_exists( 'Wenpai_Admin_Shell', false ) || ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return;
			}
			$tab           = $this->get_current_tab( $explicit_tab );
			$display       = $this->ecosystem->get_display();
			$white_labeled = ! empty( $display['whitelabel'] );
			$brand_name    = $display['brand'];
			$ico           = static function ( $name ) {
				return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
			};
			$ver        = defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.2';
			$shell_args = array(
				'slug'               => self::PAGE_SLUG,
				'name'               => $brand_name,
				'mark_html'          => self::brand_mark_svg(),
				'home_url'           => $this->get_tab_url( 'overview' ),
				'current'            => $tab,
				'tabs'               => $this->get_tabs(),
				'row_icon_style'     => 'bare',
				'whitelabel'         => $white_labeled,
				'help_url'           => $this->get_tab_url( 'help' ),
				'help_label'         => '帮助',
				'help_icon_html'     => $ico( 'help' ),
				'feedback_url'       => $display['feedback_url'],
				'feedback_label'     => '反馈',
				'feedback_icon_html' => $ico( 'feedback' ),
				'version'            => $display['plugin_name'] . ' ' . $ver,
				'doc_url'            => $display['docs_url'],
				'doc_label'          => '使用文档',
			);

			Wenpai_Admin_Shell::open( $shell_args );
			$this->render_flash_notice();
			$map = array(
				'overview' => 'WPCaptcha_Admin_Overview',
				'engines'  => 'WPCaptcha_Admin_Engines',
				'forms'    => 'WPCaptcha_Admin_Forms',
				'tools'    => 'WPCaptcha_Admin_Tools',
				'help'     => 'WPCaptcha_Admin_Help',
			);
			$cls = isset( $map[ $tab ] ) ? $map[ $tab ] : 'WPCaptcha_Admin_Overview';
			if ( class_exists( $cls ) ) {
				call_user_func( array( $cls, 'render' ), $this );
			}
			Wenpai_Admin_Shell::close( $shell_args );
		}

		public function handle_post_actions( $request_override = null ) {
			$is_test_call = is_array( $request_override );
			if ( ! $is_test_call ) {
				if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '' ) ) {
					return null;
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified immediately below.
				$data = $_POST;
			} else {
				$data = $request_override;
			}

			if ( empty( $data['wpcaptcha_action'] ) ) {
				return null;
			}
			$action  = self::clean_key( $data['wpcaptcha_action'] );
			$allowed = array( 'wpcaptcha_save_engines', 'wpcaptcha_save_forms', 'wpcaptcha_save_tools', 'wpcaptcha_probe_nodes', 'wpcaptcha_reset_circuit', 'wpcaptcha_export_settings', 'wpcaptcha_reset_settings' );
			if ( ! in_array( $action, $allowed, true ) ) {
				return null;
			}
			if ( function_exists( 'current_user_can' ) && ! current_user_can( self::CAPABILITY ) ) {
				return array( 'ok' => false, 'error' => 'forbidden' );
			}
			$nonce = isset( $data['_wpnonce'] ) ? (string) $data['_wpnonce'] : '';
			if ( function_exists( 'wp_unslash' ) ) {
				$nonce = (string) wp_unslash( $nonce );
			}
			if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, $action ) ) {
				return array( 'ok' => false, 'error' => 'invalid_nonce' );
			}

			$result = $this->dispatch_action( $action, $data );
			if ( 'wpcaptcha_export_settings' === $action ) {
				if ( ! $is_test_call && ! defined( 'WPCAPTCHA_TESTING' ) ) {
					if ( function_exists( 'nocache_headers' ) ) {
						nocache_headers();
					}
					header( 'Content-Type: application/json; charset=utf-8' );
					header( 'Content-Disposition: attachment; filename="wpcaptcha-settings.json"' );
					echo $result['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON export download.
					exit;
				}
				return $result;
			}
			$this->set_flash_notice( $result['level'], $result['message'] );
			if ( ! $is_test_call && ! defined( 'WPCAPTCHA_TESTING' ) && function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $this->get_tab_url( $result['redirect_tab'] ) );
				exit;
			}
			return $result;
		}

		private function dispatch_action( $action, array $data ) {
			if ( 'wpcaptcha_save_engines' === $action ) {
				$saved = $this->save_engines_settings( $data );
				if ( ! empty( $saved['swapped_sitekey'] ) ) {
					return array( 'ok' => true, 'level' => 'warn', 'message' => '检测到站点公钥栏填写了服务端密钥前缀，已跳过公钥保存，请核对公钥与服务端密钥栏位。', 'redirect_tab' => 'engines', 'settings' => $saved['settings'] );
				}
				if ( ! empty( $saved['invalid_secret'] ) ) {
					return array( 'ok' => true, 'level' => 'warn', 'message' => '检测到服务端密钥格式异常或误填了站点公钥，已跳过该密钥保存，请核对后重新输入。', 'redirect_tab' => 'engines', 'settings' => $saved['settings'] );
				}
				return array( 'ok' => true, 'level' => 'ok', 'message' => '验证服务设置已保存。', 'redirect_tab' => 'engines', 'settings' => $saved['settings'] );
			}
			if ( 'wpcaptcha_save_forms' === $action ) {
				return array( 'ok' => true, 'level' => 'ok', 'message' => '表单防护开关已保存。', 'redirect_tab' => 'forms', 'settings' => $this->save_forms_settings( $data ) );
			}
			if ( 'wpcaptcha_save_tools' === $action ) {
				$keep = ! empty( $data['keep_data_on_uninstall'] ) && '0' !== (string) $data['keep_data_on_uninstall'];
				return array( 'ok' => true, 'level' => 'ok', 'message' => '卸载保留设置已保存。', 'redirect_tab' => 'tools', 'settings' => $this->options->update( array( 'keep_data_on_uninstall' => $keep ) ) );
			}
			if ( 'wpcaptcha_probe_nodes' === $action ) {
				$probe = $this->run_node_probe();
				return array(
					'ok'           => true,
					'level'        => $probe['all_ok'] ? 'ok' : 'warn',
					'message'      => $probe['all_ok'] ? '节点连通性探测完成，当前启用节点均可达。' : '节点探测完成，部分节点存在异常，请查看下方详情。',
					'redirect_tab' => 'tools',
					'probe'        => $probe,
				);
			}
			if ( 'wpcaptcha_reset_circuit' === $action ) {
				$tab = isset( $data['redirect_tab'] ) ? $this->normalize_tab( (string) $data['redirect_tab'] ) : 'tools';
				return array( 'ok' => true, 'level' => 'ok', 'message' => '已重置全部验证服务的熔断状态。', 'redirect_tab' => $tab, 'reset' => WPCaptcha_CLI::reset_circuit_breakers() );
			}
			if ( 'wpcaptcha_export_settings' === $action ) {
				$snapshot = $this->options->get_public_snapshot();
				foreach ( WPCaptcha_Options::get_secret_keys() as $secret_key ) {
					unset( $snapshot[ $secret_key ] );
				}
				$payload = array(
					'plugin'      => 'wpcaptcha',
					'version'     => defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.0',
					'exported_at' => gmdate( 'c' ),
					'settings'    => $snapshot,
				);
				return array( 'ok' => true, 'payload' => $payload, 'json' => json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
			}
			$defaults = WPCaptcha_Options::get_defaults();
			if ( function_exists( 'update_option' ) ) {
				update_option( WPCaptcha_Options::OPTION_NAME, $defaults );
			}
			return array( 'ok' => true, 'level' => 'ok', 'message' => '已恢复为默认设置。', 'redirect_tab' => 'tools', 'settings' => $defaults );
		}

		private function save_engines_settings( array $data ) {
			$unslash = static function ( $val ) {
				return function_exists( 'wp_unslash' ) ? (string) wp_unslash( $val ) : (string) $val;
			};
			$swapped_sitekey = false;
			$wy_sitekey_raw  = isset( $data['wordyeah_site_key'] ) ? trim( $unslash( $data['wordyeah_site_key'] ) ) : '';
			$wy_sitekey_low  = strtolower( $wy_sitekey_raw );
			foreach ( array( 'wy_sk_', 'sk_', 'wy_secret_', 'secret_' ) as $forbidden_prefix ) {
				if ( '' !== $wy_sitekey_raw && 0 === strpos( $wy_sitekey_low, $forbidden_prefix ) ) {
					$swapped_sitekey = true;
					break;
				}
			}

			$payload = array(
				'primary_engine'          => isset( $data['primary_engine'] ) ? $unslash( $data['primary_engine'] ) : 'wordyeah',
				'fallback_engine'         => ! empty( $data['client_fallback'] ) && '0' !== (string) $data['client_fallback'] ? 'wordyeah' : 'none',
				'fail_open_l1'            => ! empty( $data['fail_open_l1'] ) && '0' !== (string) $data['fail_open_l1'],
				'recaptcha_use_cn_mirror' => ! empty( $data['recaptcha_use_cn_mirror'] ) && '0' !== (string) $data['recaptcha_use_cn_mirror'],
				'turnstile_site_key'      => isset( $data['turnstile_site_key'] ) ? $unslash( $data['turnstile_site_key'] ) : '',
				'recaptcha_site_key'      => isset( $data['recaptcha_site_key'] ) ? $unslash( $data['recaptcha_site_key'] ) : '',
			);
			if ( ! $swapped_sitekey && array_key_exists( 'wordyeah_site_key', $data ) ) {
				$payload['wordyeah_site_key'] = $wy_sitekey_raw;
			}
			foreach ( array( 'wordyeah_endpoint', 'wordyeah_fallback_endpoint', 'wordyeah_verify_endpoint', 'wordyeah_fallback_verify_endpoint', 'wordyeah_widget_url', 'wordyeah_fallback_widget_url', 'recaptcha_mode' ) as $key ) {
				if ( isset( $data[ $key ] ) ) {
					$payload[ $key ] = $unslash( $data[ $key ] );
				}
			}
			if ( array_key_exists( 'circuit_breaker_enabled', $data ) ) {
				$payload['circuit_breaker_enabled'] = ! empty( $data['circuit_breaker_enabled'] ) && '0' !== (string) $data['circuit_breaker_enabled'];
			}
			if ( isset( $data['circuit_breaker_threshold'] ) && '' !== trim( $unslash( $data['circuit_breaker_threshold'] ) ) ) {
				$payload['circuit_breaker_threshold'] = (int) $unslash( $data['circuit_breaker_threshold'] );
			}
			$invalid_secret = false;
			foreach ( WPCaptcha_Options::get_secret_keys() as $secret_key ) {
				if ( isset( $data[ $secret_key ] ) && '' !== trim( $unslash( $data[ $secret_key ] ) ) ) {
					$candidate = trim( $unslash( $data[ $secret_key ] ) );
					$cand_low  = strtolower( $candidate );
					$is_pub_pk = ( 'wordyeah_secret_key' === $secret_key )
						&& ( 0 === strpos( $cand_low, 'wy_pk_' ) || 0 === strpos( $cand_low, 'pk_' ) || 0 === strpos( $cand_low, 'wy_site_' ) );
					if ( $is_pub_pk || strlen( $candidate ) < 6 || 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $candidate ) ) {
						$invalid_secret = true;
						continue;
					}
					$payload[ $secret_key ] = $candidate;
				}
			}
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( WPCaptcha_Engine_Manager::CONFIG_ERROR_TRANSIENT );
			}
			return array(
				'settings'        => $this->options->update( $payload ),
				'swapped_sitekey' => $swapped_sitekey,
				'invalid_secret'  => $invalid_secret,
			);
		}

		private function save_forms_settings( array $data ) {
			$enabled = array();
			$posted  = isset( $data['forms'] ) && is_array( $data['forms'] ) ? $data['forms'] : array();
			foreach ( array( 'login', 'register', 'lostpassword', 'comment', 'woocommerce', 'cf7', 'wpforms', 'elementor' ) as $slug ) {
				if ( ! empty( $posted[ $slug ] ) && '0' !== (string) $posted[ $slug ] ) {
					$enabled[] = $slug;
				}
			}
			return $this->options->update( array( 'enabled_forms' => $enabled ) );
		}

		/**
		 * Build dynamic probe targets from active primary and fallback engines.
		 *
		 * @return array
		 */
		public function get_probe_targets() {
			return WPCaptcha_Admin_Tools::get_probe_targets( $this );
		}

		private function run_node_probe() {
			return WPCaptcha_Admin_Tools::run_node_probe( $this );
		}

		private function set_flash_notice( $level, $message ) {
			if ( function_exists( 'set_transient' ) ) {
				$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
				set_transient( self::NOTICE_TRANSIENT_PREFIX . $uid, array( 'level' => (string) $level, 'message' => (string) $message ), 60 );
			}
		}

		private function render_flash_notice() {
			$uid    = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$key    = self::NOTICE_TRANSIENT_PREFIX . $uid;
			$notice = function_exists( 'get_transient' ) ? get_transient( $key ) : false;
			if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
				return;
			}
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $key );
			}
			Wenpai_Admin_UI::notice( array( 'level' => isset( $notice['level'] ) ? (string) $notice['level'] : 'info', 'text' => (string) $notice['message'], 'fade' => true ) );
		}

		private function normalize_tab( $tab ) {
			$tab = self::clean_key( $tab );
			return in_array( $tab, array( 'overview', 'engines', 'forms', 'tools', 'help' ), true ) ? $tab : 'overview';
		}

		private static function clean_key( $raw ) {
			return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $raw ) );
		}
	}
}
