<?php
/**
 * WenPai ecosystem integration: L0 suite contracts (white-label display, site diagnostics,
 * WPCY service status), site binding, offline-safe entitlement, and sibling detection.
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

		const DEFAULT_BRAND        = '文派验证';
		const DEFAULT_PLUGIN_NAME  = 'WPCaptcha';
		const DEFAULT_SUBTITLE     = '登录、评论与表单多重验证码聚合防护';
		const DEFAULT_HOMEPAGE_URL = 'https://wpcy.com/captcha';
		const DEFAULT_DOCS_URL     = 'https://wpcy.com/captcha';
		const DEFAULT_FEEDBACK_URL = 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpcaptcha';

		/** @var WPCaptcha_Options|null */
		private $options = null;

		/** @var WPCaptcha_Engine_Manager|null */
		private $engine_manager = null;

		/** @var bool */
		private $hooks_registered = false;

		/**
		 * Constructor.
		 *
		 * @param WPCaptcha_Options|null        $options        Optional options repository.
		 * @param WPCaptcha_Engine_Manager|null $engine_manager Optional engine manager.
		 */
		public function __construct( $options = null, $engine_manager = null ) {
			if ( $options instanceof WPCaptcha_Options ) {
				$this->options = $options;
			}
			if ( $engine_manager instanceof WPCaptcha_Engine_Manager ) {
				$this->engine_manager = $engine_manager;
			}
		}

		/**
		 * Bind live runtime dependencies.
		 *
		 * @param WPCaptcha_Options        $options        Options repository.
		 * @param WPCaptcha_Engine_Manager $engine_manager Engine manager.
		 * @return void
		 */
		public function bind_runtime( WPCaptcha_Options $options, WPCaptcha_Engine_Manager $engine_manager ) {
			$this->options        = $options;
			$this->engine_manager = $engine_manager;
		}

		/**
		 * Register WenPai L0 suite hooks idempotently.
		 *
		 * @return void
		 */
		public function register_hooks() {
			if ( $this->hooks_registered || ! function_exists( 'add_filter' ) ) {
				return;
			}

			add_filter( 'wenpai_site_diagnostics', array( $this, 'filter_site_diagnostics' ) );
			add_filter( 'wenpai_admin_ui_site_diagnostics', array( $this, 'filter_site_diagnostics' ) );
			add_filter( 'wpcy_service_status', array( $this, 'filter_service_status' ), 10, 2 );

			$this->hooks_registered = true;
		}

		/**
		 * Reset hook registration flag for isolated unit tests.
		 *
		 * @internal
		 * @return void
		 */
		public function reset_hooks_for_tests() {
			$this->hooks_registered = false;
		}

		/**
		 * Resolve white-label display metadata via the shared `wenpai_plugin_display` contract.
		 *
		 * @return array{
		 *     brand: string,
		 *     name: string,
		 *     plugin_name: string,
		 *     menu_label: string,
		 *     subtitle: string,
		 *     homepage_url: string,
		 *     docs_url: string,
		 *     help_url: string,
		 *     feedback_url: string,
		 *     whitelabel: bool,
		 *     hide_links: bool
		 * }
		 */
		public function get_display() {
			$binding    = $this->get_site_binding();
			$binding_wl = ! empty( $binding['white_label'] );
			if ( function_exists( 'apply_filters' ) ) {
				$binding_wl = (bool) apply_filters( 'wpcaptcha_white_label', $binding_wl, $binding );
			}

			$initial_brand = ( $binding_wl && '' !== trim( (string) $binding['brand_name'] ) )
				? trim( (string) $binding['brand_name'] )
				: self::DEFAULT_BRAND;

			$defaults = array(
				'brand'        => $initial_brand,
				'name'         => $initial_brand,
				'plugin_name'  => self::DEFAULT_PLUGIN_NAME,
				'menu_label'   => $initial_brand,
				'subtitle'     => self::DEFAULT_SUBTITLE,
				'homepage_url' => self::DEFAULT_HOMEPAGE_URL,
				'docs_url'     => self::DEFAULT_DOCS_URL,
				'help_url'     => self::DEFAULT_DOCS_URL,
				'feedback_url' => self::DEFAULT_FEEDBACK_URL,
				'whitelabel'   => $binding_wl,
				'hide_links'   => $binding_wl,
			);

			$filtered = function_exists( 'apply_filters' )
				? apply_filters( 'wenpai_plugin_display', $defaults, 'wpcaptcha' )
				: $defaults;

			if ( ! is_array( $filtered ) ) {
				$filtered = $defaults;
			}

			$merged = array_merge( $defaults, $filtered );

			$const_wl = ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );

			$hide_links = ! empty( $merged['hide_links'] )
				|| ! empty( $merged['whitelabel'] )
				|| $binding_wl
				|| $const_wl;

			$brand = isset( $merged['brand'] ) && is_scalar( $merged['brand'] ) && '' !== trim( (string) $merged['brand'] )
				? trim( (string) $merged['brand'] )
				: $initial_brand;

			if ( $brand === $initial_brand && isset( $filtered['name'] ) && is_scalar( $filtered['name'] ) ) {
				$override_name = trim( (string) $filtered['name'] );
				if ( '' !== $override_name && $override_name !== $initial_brand ) {
					$brand = $override_name;
				}
			}

			$plugin_name = isset( $merged['plugin_name'] ) && is_scalar( $merged['plugin_name'] ) && '' !== trim( (string) $merged['plugin_name'] )
				? trim( (string) $merged['plugin_name'] )
				: self::DEFAULT_PLUGIN_NAME;

			if ( $hide_links && self::DEFAULT_PLUGIN_NAME === $plugin_name && self::DEFAULT_BRAND !== $brand ) {
				$plugin_name = $brand;
			}

			$raw_menu   = isset( $filtered['menu_label'] ) && is_scalar( $filtered['menu_label'] )
				? trim( (string) $filtered['menu_label'] )
				: '';
			$menu_label = ( '' !== $raw_menu && ( $raw_menu !== $initial_brand || $brand === $initial_brand ) )
				? $raw_menu
				: $brand;

			$subtitle = isset( $merged['subtitle'] ) && is_scalar( $merged['subtitle'] ) && '' !== trim( (string) $merged['subtitle'] )
				? trim( (string) $merged['subtitle'] )
				: self::DEFAULT_SUBTITLE;

			$homepage_url = isset( $merged['homepage_url'] ) && is_scalar( $merged['homepage_url'] )
				? trim( (string) $merged['homepage_url'] )
				: '';
			$docs_url     = isset( $merged['docs_url'] ) && is_scalar( $merged['docs_url'] )
				? trim( (string) $merged['docs_url'] )
				: '';
			$help_url     = isset( $merged['help_url'] ) && is_scalar( $merged['help_url'] )
				? trim( (string) $merged['help_url'] )
				: '';
			$feedback_url = isset( $merged['feedback_url'] ) && is_scalar( $merged['feedback_url'] )
				? trim( (string) $merged['feedback_url'] )
				: '';

			if ( $hide_links ) {
				if ( self::DEFAULT_HOMEPAGE_URL === $homepage_url ) {
					$homepage_url = '';
				}
				if ( self::DEFAULT_DOCS_URL === $docs_url ) {
					$docs_url = '';
				}
				if ( self::DEFAULT_DOCS_URL === $help_url ) {
					$help_url = '';
				}
				if ( self::DEFAULT_FEEDBACK_URL === $feedback_url ) {
					$feedback_url = '';
				}
			}

			return array(
				'brand'        => $brand,
				'name'         => $brand,
				'plugin_name'  => $plugin_name,
				'menu_label'   => $menu_label,
				'subtitle'     => $subtitle,
				'homepage_url' => $homepage_url,
				'docs_url'     => $docs_url,
				'help_url'     => $help_url,
				'feedback_url' => $feedback_url,
				'whitelabel'   => $hide_links,
				'hide_links'   => $hide_links,
			);
		}

		/**
		 * Filter `wenpai_site_diagnostics` and `wenpai_admin_ui_site_diagnostics` (D-54).
		 *
		 * Strictly secret-free: never exposes site keys, secret keys, or raw tokens.
		 *
		 * @param mixed $entries Existing diagnostic entries.
		 * @return array
		 */
		public function filter_site_diagnostics( $entries ) {
			if ( ! is_array( $entries ) ) {
				$entries = array();
			}

			$display = $this->get_display();
			$snap    = $this->collect_status_snapshot();

			$entries['wpcaptcha'] = array(
				'slug'        => 'wpcaptcha',
				'name'        => $display['brand'],
				'label'       => $display['brand'],
				'plugin_name' => $display['plugin_name'],
				'version'     => $snap['version'],
				'status'      => $snap['status'],
				'summary'     => $snap['summary'],
				'items'       => $this->build_diagnostic_items( $snap ),
			);

			return $entries;
		}

		/**
		 * Filter `wpcy_service_status` for the `wpcaptcha` key in WPCY Services hub.
		 *
		 * @param mixed $status   Existing service status map.
		 * @param mixed $settings Optional WPCY settings snapshot.
		 * @return array
		 */
		public function filter_service_status( $status, $settings = array() ) {
			unset( $settings );
			if ( ! is_array( $status ) ) {
				$status = array();
			}

			$snap = $this->collect_status_snapshot();

			if ( ! empty( $snap['open_circuits'] ) ) {
				$action_label = '查看诊断';
				$settings_url = self::settings_url( array( 'tab' => 'tools' ) );
			} elseif ( ! $snap['configured'] ) {
				$action_label = '去配置';
				$settings_url = self::settings_url( array( 'tab' => 'engines' ) );
			} else {
				$action_label = '管理设置';
				$settings_url = self::settings_url( array( 'tab' => 'overview' ) );
			}

			$status['wpcaptcha'] = array(
				'configured'   => $snap['configured'],
				'active'       => $snap['configured'] && empty( $snap['open_circuits'] ),
				'status'       => $snap['status'],
				'state'        => $snap['state'],
				'pill'         => $snap['pill'],
				'summary'      => $snap['summary'],
				'action_label' => $action_label,
				'action_url'   => $settings_url,
				'settings_url' => $settings_url,
			);

			return $status;
		}

		/**
		 * Build secret-free environment & support diagnostics card config for `Wenpai_Admin_UI::help_page()`.
		 *
		 * @return array
		 */
		public function build_help_diagnostics() {
			$display = $this->get_display();
			$snap    = $this->collect_status_snapshot();
			$items   = array_merge(
				array(
					array(
						'label' => '当前版本',
						'value' => $snap['version'],
					),
				),
				$this->build_diagnostic_items( $snap )
			);

			$forms_text = ! empty( $snap['enabled_forms_labels'] )
				? implode( '、', $snap['enabled_forms_labels'] )
				: '未开启';

			$copy_lines = array(
				'Plugin: ' . $display['plugin_name'] . ' ' . $snap['version'],
				'Runtime: WP ' . $snap['wp_version'] . ' / PHP ' . $snap['php_version'],
				'Primary Engine: ' . $snap['primary_engine'] . ' (' . ( $snap['configured'] ? 'configured' : 'unconfigured' ) . ')',
				'Fallback: ' . $snap['fallback_engine'],
				'Circuit Breaker: ' . ( $snap['circuit_breaker_enabled'] ? 'enabled' : 'disabled' ),
				'Fail-Open: ' . ( $snap['fail_open_l1'] ? 'enabled' : 'disabled' ),
				'Login Bypass Constant: ' . ( $snap['login_bypass_constant'] ? 'active (WPCAPTCHA_DISABLE_LOGIN)' : 'inactive' ),
				'Circuits: ' . ( ! empty( $snap['open_circuits'] ) ? 'open (' . implode( ',', $snap['open_circuits'] ) . ')' : 'closed' ),
				'Protected Forms: ' . $forms_text,
			);

			return array(
				'title'     => '环境与支持信息',
				'desc'      => '提交问题排查时可复制以下脱敏摘要',
				'meta'      => sprintf( '%1$s %2$s · PHP %3$s', $display['plugin_name'], $snap['version'], $snap['php_version'] ),
				'icon'      => 'info',
				'items'     => $items,
				'copy_text' => implode( "\n", $copy_lines ),
				'note'      => '仅包含版本号、默认验证服务、防护表单范围与灾备状态，不含站点密钥或服务端密钥。',
			);
		}

		/**
		 * Resolve canonical WPCaptcha admin settings URL respecting suite menu grouping.
		 *
		 * @param array $extra Optional query args.
		 * @return string
		 */
		public static function settings_url( array $extra = array() ) {
			if ( class_exists( 'Wenpai_Admin_Menu', false ) && function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
				$url = (string) Wenpai_Admin_Menu::url( 'wpcaptcha', $extra );
				if ( '' !== $url ) {
					return $url;
				}
			}

			$query = array_merge( array( 'page' => 'wpcaptcha' ), $extra );
			$path  = 'options-general.php?' . http_build_query( $query );
			return function_exists( 'admin_url' ) ? (string) admin_url( $path ) : $path;
		}

		/**
		 * Collect strictly secret-free runtime status snapshot.
		 *
		 * @return array
		 */
		public function collect_status_snapshot() {
			$options  = $this->resolve_options();
			$manager  = $this->resolve_engine_manager();
			$settings = $options->get_all();

			$version         = defined( 'WPCAPTCHA_VERSION' ) ? (string) WPCAPTCHA_VERSION : '1.0.2';
			$primary_engine          = isset( $settings['primary_engine'] ) ? (string) $settings['primary_engine'] : 'wordyeah';
			$fallback_engine         = isset( $settings['fallback_engine'] ) ? (string) $settings['fallback_engine'] : 'wordyeah';
			$fail_open               = ! empty( $settings['fail_open_l1'] );
			$circuit_breaker_enabled = ! array_key_exists( 'circuit_breaker_enabled', $settings ) || ! empty( $settings['circuit_breaker_enabled'] );
			$login_bypass_constant   = class_exists( 'WPCaptcha_Engine_Manager', false ) && WPCaptcha_Engine_Manager::is_login_disabled_by_constant();
			$enabled_forms           = isset( $settings['enabled_forms'] ) && is_array( $settings['enabled_forms'] )
				? array_values( $settings['enabled_forms'] )
				: array();

			$primary_label = self::engine_label( $primary_engine );
			$configured    = false;
			if ( null !== $manager ) {
				$engine_obj = $manager->get_engine( $primary_engine );
				if ( null !== $engine_obj ) {
					$configured = (bool) $engine_obj->is_configured();
				}
			} else {
				$site_key_field   = $primary_engine . '_site_key';
				$secret_key_field = $primary_engine . '_secret_key';
				$configured       = ! empty( $settings[ $site_key_field ] ) && ! empty( $settings[ $secret_key_field ] );
			}

			$open_circuits = array();
			if ( null !== $manager ) {
				foreach ( $manager->get_circuit_status() as $engine_id => $cb ) {
					if ( isset( $cb['state'] ) && 'open' === $cb['state'] ) {
						$open_circuits[] = (string) $engine_id;
					}
				}
			}

			$form_labels = array();
			foreach ( $enabled_forms as $slug ) {
				$form_labels[] = self::form_label( (string) $slug );
			}

			if ( ! empty( $open_circuits ) ) {
				$state   = 'warn';
				$status  = 'degraded';
				$pill    = '熔断降级';
				$summary = sprintf(
					'%1$s熔断冷却中（%2$s）',
					$primary_label,
					$fail_open ? '应急放行生效' : '严格拦截'
				);
			} elseif ( ! $configured ) {
				$state   = 'warn';
				$status  = 'unconfigured';
				$pill    = '待配置';
				$summary = sprintf( '%s尚未配置站点密钥', $primary_label );
			} else {
				$state   = 'ok';
				$status  = 'active';
				$pill    = '运行中';
				$summary = sprintf(
					'%1$s · 已保护 %2$d 项表单%3$s',
					$primary_label,
					count( $enabled_forms ),
					$fail_open ? ' · 应急放行开启' : ''
				);
			}

			return array(
				'version'                 => $version,
				'primary_engine'          => $primary_engine,
				'primary_label'           => $primary_label,
				'fallback_engine'         => $fallback_engine,
				'configured'              => $configured,
				'fail_open_l1'            => $fail_open,
				'circuit_breaker_enabled' => $circuit_breaker_enabled,
				'login_bypass_constant'   => $login_bypass_constant,
				'open_circuits'           => $open_circuits,
				'enabled_forms'           => $enabled_forms,
				'enabled_forms_labels'    => $form_labels,
				'wp_version'              => self::wp_version(),
				'php_version'             => PHP_VERSION,
				'state'                   => $state,
				'status'                  => $status,
				'pill'                    => $pill,
				'summary'                 => $summary,
			);
		}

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
		 * Check whether white-label mode is enabled via site binding, constants, or `wenpai_plugin_display`.
		 *
		 * @return bool
		 */
		public function is_white_labeled() {
			$display = $this->get_display();
			return ! empty( $display['whitelabel'] );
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

			$primary  = (string) $this->resolve_options()->get( 'primary_engine', 'wordyeah' );
			$yielding = $active && 'wordyeah' === $primary;

			return array(
				'active'   => $active,
				'yielding' => $yielding,
				'notice'   => $active
					? ( $yielding
						? '已检测到独立无言验证插件并自动暂停重叠表单挂载，避免双框冲突。'
						: '已检测到独立无言验证插件，当前验证服务非无言验证，请确认未对同一表单重复开启保护。' )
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

		/**
		 * Build secret-free diagnostic rows shared by `wenpai_site_diagnostics` and Help tab.
		 *
		 * @param array $snap Output of collect_status_snapshot().
		 * @return array
		 */
		private function build_diagnostic_items( array $snap ) {
			$forms_value = ! empty( $snap['enabled_forms_labels'] )
				? implode( '、', $snap['enabled_forms_labels'] )
				: '未开启任何表单';

			$fallback_text = 'wordyeah' === $snap['fallback_engine'] ? '无言验证兜底' : '已关闭';
			$failopen_text = $snap['fail_open_l1'] ? '开启' : '关闭';
			$circuit_text  = empty( $snap['circuit_breaker_enabled'] )
				? '已关闭'
				: ( ! empty( $snap['open_circuits'] ) ? '熔断冷却中' : '正常闭合' );

			$items = array(
				array(
					'label' => '验证服务',
					'value' => $snap['primary_label'] . '（' . ( $snap['configured'] ? '已配置' : '待配置' ) . '）',
					'tone'  => $snap['configured'] ? 'ok' : 'warn',
				),
				array(
					'label' => '防护表单',
					'value' => $forms_value,
				),
				array(
					'label' => '灾备与应急放行',
					'value' => sprintf( '超时兜底：%1$s · 应急放行：%2$s · 熔断器：%3$s', $fallback_text, $failopen_text, $circuit_text ),
					'tone'  => ! empty( $snap['open_circuits'] ) ? 'warn' : 'ok',
				),
				array(
					'label' => 'WordPress / PHP',
					'value' => sprintf( 'WP %1$s / PHP %2$s', $snap['wp_version'], $snap['php_version'] ),
				),
			);

			if ( ! empty( $snap['login_bypass_constant'] ) ) {
				$items[] = array(
					'label' => '应急逃生开关',
					'value' => '已通过 WPCAPTCHA_DISABLE_LOGIN 跳过登录验证',
					'tone'  => 'warn',
				);
			}

			return $items;
		}

		/**
		 * Resolve options repository safely.
		 *
		 * @return WPCaptcha_Options
		 */
		private function resolve_options() {
			if ( $this->options instanceof WPCaptcha_Options ) {
				return $this->options;
			}
			$manager = $this->resolve_engine_manager();
			if ( null !== $manager ) {
				return $manager->get_options();
			}
			return new WPCaptcha_Options();
		}

		/**
		 * Resolve engine manager safely.
		 *
		 * @return WPCaptcha_Engine_Manager|null
		 */
		private function resolve_engine_manager() {
			if ( $this->engine_manager instanceof WPCaptcha_Engine_Manager ) {
				return $this->engine_manager;
			}
			if ( class_exists( 'WPCaptcha_Interop', false ) ) {
				return WPCaptcha_Interop::get_manager();
			}
			return null;
		}

		/**
		 * Map engine slug to user-facing display label.
		 *
		 * @param string $engine_id Engine slug.
		 * @return string
		 */
		private static function engine_label( $engine_id ) {
			$map = array(
				'wordyeah'  => '无言验证',
				'turnstile' => 'Cloudflare Turnstile',
				'recaptcha' => 'Google reCAPTCHA.net',
			);
			return isset( $map[ $engine_id ] ) ? $map[ $engine_id ] : (string) $engine_id;
		}

		/**
		 * Map protected form slug to user-facing display label.
		 *
		 * @param string $slug Form slug.
		 * @return string
		 */
		private static function form_label( $slug ) {
			$map = array(
				'login'        => '登录',
				'register'     => '注册',
				'lostpassword' => '找回密码',
				'comment'      => '评论',
				'woocommerce'  => 'WooCommerce',
				'cf7'          => 'Contact Form 7',
				'wpforms'      => 'WPForms',
				'elementor'    => 'Elementor Pro',
			);
			return isset( $map[ $slug ] ) ? $map[ $slug ] : (string) $slug;
		}

		/**
		 * Resolve WordPress core version string safely.
		 *
		 * @return string
		 */
		private static function wp_version() {
			if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
				return $GLOBALS['wp_version'];
			}
			if ( function_exists( 'get_bloginfo' ) ) {
				$ver = (string) get_bloginfo( 'version' );
				if ( '' !== $ver && 0 !== strpos( $ver, 'http' ) ) {
					return $ver;
				}
			}
			return '未知';
		}
	}
}
