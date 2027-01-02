<?php
/**
 * Multi-engine captcha dispatcher with 3s circuit breaker, client fallback routing,
 * AI Agent policy filter/action hooks, Fail-Open L1 protection, and zero-PII daily metrics.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Engine_Manager' ) ) {

	class WPCaptcha_Engine_Manager {

		const CB_TRANSIENT_PREFIX   = 'wpcaptcha_cb_';
		const HEALTH_PROBE_PREFIX   = 'wpcaptcha_health_';
		const HEALTH_PROBE_TTL      = 30;
		const CONFIG_ERROR_TRANSIENT = 'wpcaptcha_config_error_alert';
		const DAILY_STATS_OPTION    = 'wpcaptcha_daily_stats';
		const FAILOPEN_COUNT_OPT    = 'wpcaptcha_failopen_count';
		const MAX_STATS_DAYS        = 30;

		/** @var WPCaptcha_Options */
		private $options;

		/** @var WPCaptcha_FailOpen_L1 */
		private $failopen_l1;

		/** @var array */
		private $engines = array();

		public function __construct( WPCaptcha_Options $options, WPCaptcha_FailOpen_L1 $failopen_l1 ) {
			$this->options     = $options;
			$this->failopen_l1 = $failopen_l1;

			$this->register_engine( new WPCaptcha_Engine_WordYeah( $options ) );
			$this->register_engine( new WPCaptcha_Engine_Turnstile( $options ) );
			$this->register_engine( new WPCaptcha_Engine_Recaptcha( $options ) );
		}

		public function register_engine( WPCaptcha_Engine_Interface $engine ) {
			$this->engines[ $engine->get_id() ] = $engine;
		}

		public function get_engine( $engine_id ) {
			$engine_id = (string) $engine_id;
			return isset( $this->engines[ $engine_id ] ) ? $this->engines[ $engine_id ] : null;
		}

		public function get_engines() {
			return $this->engines;
		}

		public function get_options() {
			return $this->options;
		}

		public function get_failopen_l1() {
			return $this->failopen_l1;
		}

		/**
		 * Whether emergency login bypass constant WPCAPTCHA_DISABLE_LOGIN is active.
		 *
		 * @return bool
		 */
		public static function is_login_disabled_by_constant() {
			return defined( 'WPCAPTCHA_DISABLE_LOGIN' ) && (bool) constant( 'WPCAPTCHA_DISABLE_LOGIN' );
		}

		/**
		 * Check whether a verification context belongs to a WordPress or WooCommerce login flow.
		 *
		 * @param array $context Verification context.
		 * @return bool
		 */
		public static function is_login_context( array $context = array() ) {
			$login_keys = array( 'login', 'wp_login', 'woocommerce_login', 'woo_login' );
			foreach ( array( 'scene', 'action' ) as $k ) {
				if ( isset( $context[ $k ] ) && is_scalar( $context[ $k ] ) ) {
					if ( in_array( strtolower( trim( (string) $context[ $k ] ) ), $login_keys, true ) ) {
						return true;
					}
				}
			}
			return false;
		}

		/**
		 * Check whether the active (or requested) captcha engine has complete credentials configured.
		 *
		 * @param array $context Optional context containing 'engine' override.
		 * @return bool
		 */
		public function is_active_engine_configured( array $context = array() ) {
			$engine_id = isset( $context['engine'] ) && isset( $this->engines[ $context['engine'] ] )
				? (string) $context['engine']
				: (string) $this->options->get( 'primary_engine', 'wordyeah' );
			$engine = $this->get_engine( $engine_id );
			if ( null === $engine ) {
				$engine = $this->get_engine( 'wordyeah' );
			}
			return null !== $engine && $engine->is_configured();
		}

		/**
		 * Map any internal/upstream error code to calm, localized Chinese frontend copy.
		 *
		 * @param string $code Machine error code (with or without wpcaptcha_ prefix).
		 * @return string
		 */
		public static function localize_error_message( $code ) {
			$norm = strtolower( trim( (string) $code ) );
			if ( 0 === strpos( $norm, 'wpcaptcha_' ) ) {
				$norm = substr( $norm, 10 );
			}

			$map = array(
				'missing_token'              => '请先完成人机验证再提交。',
				'l1_too_fast'                => '提交过快，请稍候再试。',
				'l1_honeypot'                => '系统检测到异常提交，请刷新页面后重试。',
				'l1_missing_timestamp'       => '验证会话已过期，请刷新页面后重试。',
				'l1_invalid_timestamp'       => '验证会话已过期，请刷新页面后重试。',
				'l1_invalid_signature'       => '验证会话已过期，请刷新页面后重试。',
				'l1_future_timestamp'        => '验证会话已过期，请刷新页面后重试。',
				'l1_missing_nonce'           => '验证会话已过期，请刷新页面后重试。',
				'l1_invalid_nonce'           => '验证会话已过期，请刷新页面后重试。',
				'l1_expired'                 => '验证会话已过期，请刷新页面后重试。',
				'l1_replayed'                => '验证会话已过期，请刷新页面后重试。',
				'upstream_unavailable'       => '验证服务暂时繁忙，请刷新重试。',
				'upstream_timeout'           => '验证服务暂时繁忙，请刷新重试。',
				'upstream_5xx'               => '验证服务暂时繁忙，请刷新重试。',
				'upstream_unreachable'       => '验证服务暂时繁忙，请刷新重试。',
				'http_client_missing'        => '验证服务暂时繁忙，请刷新重试。',
				'circuit_open'               => '验证服务暂时繁忙，请刷新重试。',
				'fallback_disabled'          => '验证服务暂时繁忙，请刷新重试。',
				'low_score'                  => '当前提交未通过安全评估，请刷新后重试。',
				'agent_blocked_by_filter'    => '当前请求被站点安全策略拦截。',
				'invalid_token'              => '人机验证未通过，请刷新后重试。',
				'token_too_large'            => '人机验证未通过，请刷新后重试。',
				'invalid_token_encoding'     => '人机验证未通过，请刷新后重试。',
				'invalid_response_signature' => '人机验证未通过，请刷新后重试。',
				'verification_failed'        => '人机验证未通过，请刷新后重试。',
				'missing_secret'             => '验证服务暂时繁忙，请刷新重试。',
				'invalid_secret'             => '验证服务配置异常，请联系站点管理员。',
				'unknown_engine'             => '验证服务暂时繁忙，请刷新重试。',
				'not_initialized'            => '验证服务暂时繁忙，请刷新重试。',
			);

			$msg = isset( $map[ $norm ] ) ? $map[ $norm ] : '人机验证未通过，请完成验证后重试。';
			return function_exists( '__' ) ? __( $msg, 'wpcaptcha' ) : $msg;
		}

		/**
		 * Enqueue frontend guard script and stylesheet lazily (idempotent in WordPress).
		 *
		 * @return void
		 */
		public static function enqueue_frontend_assets() {
			$version  = defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.0';
			$base_url = '';
			if ( defined( 'WPCAPTCHA_URL' ) && '' !== (string) WPCAPTCHA_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_URL, '/' ) . '/';
			} elseif ( defined( 'WPCAPTCHA_PLUGIN_URL' ) && '' !== (string) WPCAPTCHA_PLUGIN_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_PLUGIN_URL, '/' ) . '/';
			} elseif ( function_exists( 'plugins_url' ) ) {
				$base_url = rtrim( plugins_url( '../', __FILE__ ), '/' ) . '/';
			}

			if ( function_exists( 'wp_enqueue_style' ) ) {
				wp_enqueue_style(
					'wpcaptcha-front',
					$base_url . 'assets/css/wpcaptcha-front.css',
					array(),
					$version
				);
			}

			if ( function_exists( 'wp_enqueue_script' ) ) {
				wp_enqueue_script(
					'wpcaptcha-guard',
					$base_url . 'assets/js/wpcaptcha-guard.js',
					array(),
					$version,
					true
				);
			}
		}

		/**
		 * Render primary engine widget along with Fail-Open L1 hidden fields
		 * using unified .wpcaptcha-box / .wpcaptcha-container markup for wpcaptcha-guard.js.
		 *
		 * @param array $args Rendering arguments.
		 * @return string
		 */
		public function render_widget( array $args = array() ) {
			if ( self::is_login_disabled_by_constant() && self::is_login_context( $args ) ) {
				return '';
			}

			$engine_id = isset( $args['engine'] ) && isset( $this->engines[ $args['engine'] ] )
				? (string) $args['engine']
				: (string) $this->options->get( 'primary_engine', 'wordyeah' );

			$engine = $this->get_engine( $engine_id );
			if ( null === $engine ) {
				$engine = $this->get_engine( 'wordyeah' );
			}

			// Anti-lockout guard (P0-WPC-01): never inject a broken widget when credentials are incomplete.
			if ( null === $engine || ! $engine->is_configured() ) {
				return '';
			}

			self::enqueue_frontend_assets();

			$active_id   = $engine->get_id();
			$fallback    = (string) $this->options->get( 'fallback_engine', 'wordyeah' );
			if ( 'wordyeah' === $fallback ) {
				$wy_fallback = $this->get_engine( 'wordyeah' );
				if ( null === $wy_fallback || ! $wy_fallback->is_configured() ) {
					$fallback = 'none';
				}
			}
			$args['fallback_engine'] = $fallback;
			$timeout_ms  = (int) $this->options->get( 'client_timeout_ms', 3500 );
			$wy_sitekey  = (string) $this->options->get( 'wordyeah_site_key', '' );
			$ts_sitekey  = (string) $this->options->get( 'turnstile_site_key', '' );
			$rc_sitekey  = (string) $this->options->get( 'recaptcha_site_key', '' );
			$rc_mode     = (string) $this->options->get( 'recaptcha_mode', 'v3' );
			$rc_engine   = $this->get_engine( 'recaptcha' );
			$rc_script   = ( $rc_engine instanceof WPCaptcha_Engine_Recaptcha )
				? $rc_engine->get_script_url()
				: ( (bool) $this->options->get( 'recaptcha_use_cn_mirror', true )
					? WPCaptcha_Engine_Recaptcha::CN_SCRIPT_URL
					: WPCaptcha_Engine_Recaptcha::GLOBAL_SCRIPT_URL );

			$active_sitekey = $wy_sitekey;
			if ( 'turnstile' === $active_id ) {
				$active_sitekey = $ts_sitekey;
			} elseif ( 'recaptcha' === $active_id ) {
				$active_sitekey = $rc_sitekey;
			}

			$scene  = isset( $args['scene'] ) && is_scalar( $args['scene'] ) ? trim( (string) $args['scene'] ) : '';
			$action = class_exists( 'WPCaptcha_Engine_WordYeah' )
				? WPCaptcha_Engine_WordYeah::extract_action( $args )
				: '';

			$wy_widget          = (string) $this->options->get( 'wordyeah_widget_url', 'https://captcha.wenpai.net/v1/public/widget.js' );
			$wy_fallback_widget = (string) $this->options->get( 'wordyeah_fallback_widget_url', 'https://captcha.wuyan.org/v1/public/widget.js' );
			$wy_local_widget    = class_exists( 'WPCaptcha_Engine_WordYeah' ) ? WPCaptcha_Engine_WordYeah::get_local_widget_url() : '';
			$wy_endpoint        = (string) $this->options->get( 'wordyeah_endpoint', 'https://captcha.wenpai.net/v1/public/challenge/issue' );
			$wy_fb_endpoint     = (string) $this->options->get( 'wordyeah_fallback_endpoint', 'https://captcha.wuyan.org/v1/public/challenge/issue' );

			$attrs = array(
				'class'                           => 'wpcaptcha-box wpcaptcha-container',
				'data-engine'                     => $active_id,
				'data-primary-engine'             => $active_id,
				'data-fallback-engine'            => $fallback,
				'data-fallback'                   => $fallback,
				'data-sitekey'                    => $active_sitekey,
				'data-timeout-ms'                 => (string) $timeout_ms,
				'data-wordyeah-widget'            => $wy_widget,
				'data-wordyeah-fallback-widget'   => $wy_fallback_widget,
				'data-wordyeah-endpoint'          => $wy_endpoint,
				'data-wordyeah-fallback-endpoint' => $wy_fb_endpoint,
				'data-wordyeah-sitekey'           => $wy_sitekey,
				'data-turnstile-sitekey'          => $ts_sitekey,
				'data-recaptcha-sitekey'          => $rc_sitekey,
				'data-recaptcha-script-url'       => $rc_script,
				'data-recaptcha-mode'             => $rc_mode,
			);
			if ( '' !== $wy_local_widget ) {
				$attrs['data-wordyeah-local-widget'] = $wy_local_widget;
			}
			if ( '' !== $scene ) {
				$attrs['data-context'] = $scene;
			}
			if ( '' !== $action ) {
				$attrs['data-action'] = $action;
			}

			// Propagate white-label state and custom brand to frontend WordYeah widget (P1-WPC-09).
			$wl_meta = $this->resolve_whitelabel_meta( $args );
			if ( $wl_meta['whitelabel'] ) {
				$attrs['data-whitelabel'] = 'true';
				$args['whitelabel']       = true;
			}
			if ( '' !== $wl_meta['brand'] ) {
				$attrs['data-brand'] = $wl_meta['brand'];
				$args['brand']       = $wl_meta['brand'];
			}

			$attr_parts = array();
			foreach ( $attrs as $k => $v ) {
				$attr_parts[] = $k . '="' . self::esc_attr_safe( $v ) . '"';
			}

			$html  = '<div ' . implode( ' ', $attr_parts ) . '>';
			$html .= '<div class="wpcaptcha-slot" aria-live="polite">' . $engine->render_widget( $args ) . '</div>';
			$html .= '<input type="hidden" name="wpcaptcha_fallback_used" value="0" class="wpcaptcha-fallback-flag" />';
			if ( '' !== $scene ) {
				$html .= '<input type="hidden" name="wpcaptcha_context" value="' . self::esc_attr_safe( $scene ) . '" />';
			}
			$html .= $this->failopen_l1->render_fields( $args );
			$html .= '</div>';

			return $html;
		}

		/**
		 * Verify a token against the active engine and evaluate AI Agent policy hooks.
		 * Returns the structured verification result array.
		 *
		 * @param string $token   Optional explicit token.
		 * @param array  $context Optional context (payload, engine, action, headers, now).
		 * @return array
		 */
		public function verify( $token = '', array $context = array() ) {
			$payload = isset( $context['payload'] ) && is_array( $context['payload'] )
				? $context['payload']
				: ( isset( $_POST ) && is_array( $_POST ) ? $_POST : array() );

			$primary_engine = (string) $this->options->get( 'primary_engine', 'wordyeah' );
			$engine_id      = isset( $context['engine'] ) && isset( $this->engines[ $context['engine'] ] )
				? (string) $context['engine']
				: $primary_engine;

			$fallback_used = ! empty( $payload['wpcaptcha_fallback_used'] )
				&& '0' !== (string) $payload['wpcaptcha_fallback_used'];

			if ( $fallback_used && 'wordyeah' !== $engine_id ) {
				$configured_fallback = (string) $this->options->get( 'fallback_engine', 'wordyeah' );
				$wy_engine           = $this->get_engine( 'wordyeah' );
				if ( 'wordyeah' !== $configured_fallback || null === $wy_engine || ! $wy_engine->is_configured() ) {
					return array(
						'success'         => false,
						'engine'          => $engine_id,
						'error_code'      => 'fallback_disabled',
						'error_message'   => 'Client fallback engine is disabled or not configured.',
						'transport_error' => false,
					);
				}

				$wy_token = $this->extract_wordyeah_token( $token, $payload );
				if ( '' !== $wy_token ) {
					$engine_id = 'wordyeah';
					$token     = $wy_token;
				}
			}

			$engine = $this->get_engine( $engine_id );
			if ( null === $engine ) {
				return array(
					'success'         => false,
					'engine'          => $engine_id,
					'error_code'      => 'unknown_engine',
					'error_message'   => sprintf( 'Unknown captcha engine: %s.', $engine_id ),
					'transport_error' => false,
				);
			}

			$resolved_token = is_scalar( $token ) && '' !== trim( (string) $token )
				? trim( (string) $token )
				: ( is_scalar( $token ) ? $this->extract_engine_token( $engine, $payload ) : $token );

			if (
				'wordyeah' !== $engine_id
				&& ! isset( $context['engine'] )
				&& is_string( $resolved_token )
				&& '' === $resolved_token
				&& isset( $this->engines['wordyeah'] )
				&& $this->engines['wordyeah']->is_configured()
				&& class_exists( 'WPCaptcha_Engine_WordYeah' )
				&& WPCaptcha_Engine_WordYeah::has_agent_credentials( $context )
			) {
				$engine_id = 'wordyeah';
				$engine    = $this->get_engine( 'wordyeah' );
			}

			return $this->run_engine_verify_with_hooks( $engine, $resolved_token, $context );
		}

		/**
		 * Verify a submitted captcha request with fallback routing, circuit breaker, and Fail-Open L1.
		 * Always returns true on success or WP_Error on failure.
		 *
		 * @param string $token   Optional explicit token.
		 * @param array  $context Optional context (payload, engine, action, headers, now).
		 * @return true|WP_Error
		 */
		public function verify_request( $token = '', array $context = array() ) {
			// Emergency login escape hatch (P0-WPC-01).
			if ( self::is_login_disabled_by_constant() && self::is_login_context( $context ) ) {
				return true;
			}

			$payload = isset( $context['payload'] ) && is_array( $context['payload'] )
				? $context['payload']
				: ( isset( $_POST ) && is_array( $_POST ) ? $_POST : array() );

			$primary_engine = (string) $this->options->get( 'primary_engine', 'wordyeah' );
			$engine_id      = isset( $context['engine'] ) && isset( $this->engines[ $context['engine'] ] )
				? (string) $context['engine']
				: $primary_engine;

			// Client fallback routing: Turnstile/reCAPTCHA timed out on client and switched to WordYeah.
			$fallback_used = ! empty( $payload['wpcaptcha_fallback_used'] )
				&& '0' !== (string) $payload['wpcaptcha_fallback_used'];

			if ( $fallback_used && 'wordyeah' !== $engine_id ) {
				$configured_fallback = (string) $this->options->get( 'fallback_engine', 'wordyeah' );
				$wy_engine           = $this->get_engine( 'wordyeah' );
				if ( 'wordyeah' !== $configured_fallback || null === $wy_engine || ! $wy_engine->is_configured() ) {
					if (
						'wordyeah' === $configured_fallback
						&& self::is_login_context( $context )
						&& (bool) $this->options->get( 'fail_open_l1', true )
					) {
						return $this->handle_upstream_outage( $engine_id, $payload, 'fallback_unconfigured', $context );
					}
					$this->increment_daily_stat( 'blocked' );
					return new WP_Error(
						'wpcaptcha_fallback_disabled',
						self::localize_error_message( 'wpcaptcha_fallback_disabled' ),
						array( 'engine' => $engine_id )
					);
				}

				$wy_token = $this->extract_wordyeah_token( $token, $payload );
				if ( '' !== $wy_token ) {
					$engine_id = 'wordyeah';
					$token     = $wy_token;
					$this->increment_daily_stat( 'fallback_triggered' );
				}
			}

			$engine = $this->get_engine( $engine_id );
			if ( null === $engine ) {
				$this->increment_daily_stat( 'blocked' );
				return new WP_Error( 'wpcaptcha_unknown_engine', self::localize_error_message( 'wpcaptcha_unknown_engine' ) );
			}

			// Zero-key anti-lockout fail-open (P0-WPC-01): never block login/forms before credentials are configured.
			if ( ! $engine->is_configured() ) {
				if ( function_exists( 'do_action' ) ) {
					do_action( 'wpcaptcha_unconfigured_failopen', $engine_id, $context );
				}
				return true;
			}

			$resolved_token = '' !== trim( (string) $token )
				? trim( (string) $token )
				: $this->extract_engine_token( $engine, $payload );

			if (
				'wordyeah' !== $engine_id
				&& ! isset( $context['engine'] )
				&& '' === $resolved_token
				&& isset( $this->engines['wordyeah'] )
				&& $this->engines['wordyeah']->is_configured()
				&& class_exists( 'WPCaptcha_Engine_WordYeah' )
				&& WPCaptcha_Engine_WordYeah::has_agent_credentials( $context )
			) {
				$engine_id = 'wordyeah';
				$engine    = $this->get_engine( 'wordyeah' );
			}

			// Short-circuit before calling a known-failing upstream.
			if ( $this->is_circuit_open( $engine_id ) ) {
				return $this->handle_upstream_outage( $engine_id, $payload, 'circuit_open', $context );
			}

			// Empty token on login flow: run a 2s cached upstream probe to detect outages/5xx
			// so broken upstream never traps administrators behind missing_token.
			$has_agent_auth = 'wordyeah' === $engine_id
				&& class_exists( 'WPCaptcha_Engine_WordYeah' )
				&& WPCaptcha_Engine_WordYeah::has_agent_credentials( $context );

			if ( '' === $resolved_token && ! $has_agent_auth && self::is_login_context( $context ) ) {
				$probe = $this->probe_engine_upstream_health( $engine );
				if ( ! empty( $probe['unhealthy'] ) ) {
					$reason = ! empty( $probe['reason'] ) ? (string) $probe['reason'] : 'upstream_unreachable';
					$this->record_engine_failure( $engine_id, $reason );
					return $this->handle_upstream_outage( $engine_id, $payload, $reason, $context );
				}
			}

			$result = $this->run_engine_verify_with_hooks( $engine, $resolved_token, $context );

			if ( ! empty( $result['success'] ) ) {
				$this->record_engine_success( $engine_id );
				$this->increment_daily_stat( 'verified' );
				return true;
			}

			if ( ! empty( $result['upstream_ok'] ) ) {
				$this->record_engine_success( $engine_id );
			}

			if ( ! empty( $result['config_error'] ) ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient(
						self::CONFIG_ERROR_TRANSIENT,
						array(
							'engine'      => $engine_id,
							'error_code'  => ! empty( $result['error_code'] ) ? (string) $result['error_code'] : 'invalid_secret',
							'detected_at' => time(),
						),
						3600
					);
				}
				if ( function_exists( 'do_action' ) ) {
					do_action( 'wpcaptcha_config_error', $engine_id, $result, $context );
				}
				if ( self::is_login_context( $context ) && (bool) $this->options->get( 'fail_open_l1', true ) ) {
					return $this->handle_upstream_outage( $engine_id, $payload, 'invalid_secret', $context );
				}
			}

			if ( ! empty( $result['transport_error'] ) ) {
				$reason = ! empty( $result['error_code'] ) ? (string) $result['error_code'] : 'transport_error';
				$this->record_engine_failure( $engine_id, $reason );
				return $this->handle_upstream_outage( $engine_id, $payload, $reason, $context );
			}

			$this->increment_daily_stat( 'blocked' );
			$code = ! empty( $result['error_code'] ) ? 'wpcaptcha_' . (string) $result['error_code'] : 'wpcaptcha_verification_failed';
			$msg  = self::localize_error_message( $code );

			return new WP_Error( $code, $msg, array( 'engine' => $engine_id ) );
		}

		/**
		 * Execute engine->verify() and apply verified AI agent filter/action hooks on success.
		 *
		 * @param WPCaptcha_Engine_Interface $engine         Target captcha engine.
		 * @param mixed                      $resolved_token Resolved token.
		 * @param array                      $context        Verification context.
		 * @return array
		 */
		private function run_engine_verify_with_hooks( WPCaptcha_Engine_Interface $engine, $resolved_token, array $context ) {
			$result = $engine->verify( $resolved_token, $context );
			if ( empty( $result['success'] ) ) {
				return $result;
			}

			if ( isset( $result['principal_type'] ) && 'verified_agent' === $result['principal_type'] ) {
				$agent_id = isset( $result['agent_id'] ) ? (string) $result['agent_id'] : '';
				$allowed  = true;

				if ( function_exists( 'apply_filters' ) ) {
					$allowed = (bool) apply_filters( 'wpcaptcha_allow_verified_agent', true, $agent_id, $result, $context );
				}

				if ( ! $allowed ) {
					$result['success']         = false;
					$result['error_code']      = 'agent_blocked_by_filter';
					$result['error_message']   = 'Verified AI agent blocked by site policy filter.';
					$result['transport_error'] = false;
					$result['upstream_ok']     = true;
					return $result;
				}

				if ( function_exists( 'do_action' ) ) {
					do_action( 'wpcaptcha_agent_verified', $agent_id, $result, $context );
				}
			}

			return $result;
		}

		public function is_circuit_open( $engine_id ) {
			if ( ! (bool) $this->options->get( 'circuit_breaker_enabled', true ) ) {
				return false;
			}
			$state = $this->get_circuit_state( $engine_id );
			return ! empty( $state['open_until'] ) && (int) $state['open_until'] > time();
		}

		public function record_engine_failure( $engine_id, $reason ) {
			$state = $this->get_circuit_state( $engine_id );
			if ( ! (bool) $this->options->get( 'circuit_breaker_enabled', true ) ) {
				return $state;
			}
			$threshold = (int) $this->options->get( 'circuit_breaker_threshold', 3 );
			$cooldown  = (int) $this->options->get( 'circuit_breaker_cooldown_sec', 60 );
			$now       = time();

			$state['failures']   = (int) $state['failures'] + 1;
			$state['last_error'] = (string) $reason;
			$state['updated_at'] = $now;

			if ( $state['failures'] >= $threshold ) {
				$state['opened_at']  = $now;
				$state['open_until'] = $now + $cooldown;
			}

			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::CB_TRANSIENT_PREFIX . $engine_id, $state, max( $cooldown * 2, 300 ) );
			}

			return $state;
		}

		public function record_engine_success( $engine_id ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( self::CB_TRANSIENT_PREFIX . $engine_id );
				delete_transient( self::HEALTH_PROBE_PREFIX . $engine_id );
			}
		}

		/**
		 * Lightweight 2s cached upstream health probe used when a login flow submits an empty token.
		 *
		 * @param WPCaptcha_Engine_Interface $engine Active captcha engine.
		 * @return array{unhealthy: bool, reason: string, cached: bool}
		 */
		public function probe_engine_upstream_health( WPCaptcha_Engine_Interface $engine ) {
			$engine_id = $engine->get_id();
			$cache_key = self::HEALTH_PROBE_PREFIX . $engine_id;

			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) && array_key_exists( 'unhealthy', $cached ) ) {
					return array(
						'unhealthy' => (bool) $cached['unhealthy'],
						'reason'    => isset( $cached['reason'] ) ? (string) $cached['reason'] : '',
						'cached'    => true,
					);
				}
			}

			$endpoints = $engine->get_health_endpoints();
			if ( empty( $endpoints ) || ! is_array( $endpoints ) ) {
				return array( 'unhealthy' => false, 'reason' => '', 'cached' => false );
			}

			$has_head = function_exists( 'wp_remote_head' );
			$has_get  = function_exists( 'wp_remote_get' );
			if ( ! $has_head && ! $has_get ) {
				return array( 'unhealthy' => false, 'reason' => '', 'cached' => false );
			}

			$unhealthy   = true;
			$last_reason = 'upstream_unreachable';
			$req_args    = array(
				'timeout'     => 2,
				'redirection' => 2,
			);

			foreach ( $endpoints as $url ) {
				$url = trim( (string) $url );
				if ( '' === $url ) {
					continue;
				}
				if ( $has_head ) {
					// wenpai-lint-disable-next-line no-sync-http-on-render -- POST login fail-open 2s health probe cached 30s.
					$resp = wp_remote_head( $url, $req_args );
				} else {
					// wenpai-lint-disable-next-line no-sync-http-on-render -- POST login fail-open 2s health probe cached 30s.
					$resp = wp_remote_get( $url, $req_args );
				}

				if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
					$last_reason = 'upstream_timeout';
					continue;
				}

				$status = function_exists( 'wp_remote_retrieve_response_code' )
					? (int) wp_remote_retrieve_response_code( $resp )
					: 0;

				if ( $status >= 1 && $status < 500 ) {
					$unhealthy   = false;
					$last_reason = '';
					break;
				}
				$last_reason = $status >= 500 ? 'upstream_5xx' : 'upstream_unreachable';
			}

			$result = array(
				'unhealthy' => $unhealthy,
				'reason'    => $last_reason,
				'cached'    => false,
			);
			if ( function_exists( 'set_transient' ) ) {
				set_transient(
					$cache_key,
					array(
						'unhealthy' => $unhealthy,
						'reason'    => $last_reason,
					),
					self::HEALTH_PROBE_TTL
				);
			}

			return $result;
		}

		public function reset_circuit( $engine_id = '' ) {
			$targets = '' !== $engine_id && isset( $this->engines[ $engine_id ] )
				? array( $engine_id )
				: array_keys( $this->engines );

			foreach ( $targets as $id ) {
				$this->record_engine_success( $id );
			}

			return $targets;
		}

		public function get_circuit_status() {
			$now     = time();
			$enabled = (bool) $this->options->get( 'circuit_breaker_enabled', true );
			$report  = array();

			foreach ( array_keys( $this->engines ) as $id ) {
				$state     = $this->get_circuit_state( $id );
				$open      = $enabled && ! empty( $state['open_until'] ) && (int) $state['open_until'] > $now;
				$remaining = $open ? max( 0, (int) $state['open_until'] - $now ) : 0;

				$report[ $id ] = array(
					'enabled'              => $enabled,
					'state'                => $open ? 'open' : 'closed',
					'consecutive_failures' => $enabled ? (int) $state['failures'] : 0,
					'cooldown_remaining_s' => $remaining,
					'last_error'           => $enabled ? (string) $state['last_error'] : '',
				);
			}

			return $report;
		}

		public function get_daily_stats( $date = '' ) {
			$day     = '' !== $date ? (string) $date : gmdate( 'Y-m-d' );
			$default = array(
				'date'               => $day,
				'verified'           => 0,
				'blocked'            => 0,
				'fallback_triggered' => 0,
				'failopen_passed'    => 0,
			);
			$all = function_exists( 'get_option' ) ? get_option( self::DAILY_STATS_OPTION, array() ) : array();
			if ( ! is_array( $all ) || ! isset( $all[ $day ] ) || ! is_array( $all[ $day ] ) ) {
				return $default;
			}

			return array_merge( $default, $all[ $day ] );
		}

		public function get_failopen_count() {
			return function_exists( 'get_option' ) ? (int) get_option( self::FAILOPEN_COUNT_OPT, 0 ) : 0;
		}

		private function handle_upstream_outage( $engine_id, array $payload, $reason, array $context ) {
			if ( ! (bool) $this->options->get( 'fail_open_l1', true ) ) {
				$this->increment_daily_stat( 'blocked' );
				return new WP_Error(
					'wpcaptcha_upstream_unavailable',
					self::localize_error_message( 'wpcaptcha_upstream_unavailable' ),
					array( 'engine' => $engine_id, 'reason' => $reason )
				);
			}

			$now       = isset( $context['now'] ) ? (float) $context['now'] : null;
			$l1_result = $this->failopen_l1->verify( $payload, $now );

			if ( true === $l1_result ) {
				$this->increment_failopen_audit_count();
				$this->increment_daily_stat( 'failopen_passed' );
				if ( function_exists( 'do_action' ) ) {
					do_action( 'wpcaptcha_failopen_passed', $engine_id, $reason );
				}
				return true;
			}

			$this->increment_daily_stat( 'blocked' );
			return $l1_result;
		}

		private function get_circuit_state( $engine_id ) {
			$default = array(
				'failures'   => 0,
				'opened_at'  => 0,
				'open_until' => 0,
				'last_error' => '',
				'updated_at' => 0,
			);
			$raw = function_exists( 'get_transient' ) ? get_transient( self::CB_TRANSIENT_PREFIX . $engine_id ) : false;
			return is_array( $raw ) ? array_merge( $default, $raw ) : $default;
		}

		private function extract_wordyeah_token( $token, array $payload ) {
			foreach ( array( 'wordyeah_token', 'wordyeah-token', 'altcha', 'wpcaptcha_wordyeah_token' ) as $field ) {
				if ( isset( $payload[ $field ] ) && '' !== trim( (string) $payload[ $field ] ) ) {
					return trim( (string) $payload[ $field ] );
				}
			}
			return trim( (string) $token );
		}

		private function extract_engine_token( WPCaptcha_Engine_Interface $engine, array $payload ) {
			if ( 'wordyeah' === $engine->get_id() ) {
				return $this->extract_wordyeah_token( '', $payload );
			}
			$field = $engine->get_token_field_name();
			return isset( $payload[ $field ] ) ? trim( (string) $payload[ $field ] ) : '';
		}

		private function increment_daily_stat( $metric ) {
			if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
				return;
			}
			$day = gmdate( 'Y-m-d' );
			$all = get_option( self::DAILY_STATS_OPTION, array() );
			if ( ! is_array( $all ) ) {
				$all = array();
			}
			if ( ! isset( $all[ $day ] ) || ! is_array( $all[ $day ] ) ) {
				$all[ $day ] = array( 'verified' => 0, 'blocked' => 0, 'fallback_triggered' => 0, 'failopen_passed' => 0 );
			}
			if ( isset( $all[ $day ][ $metric ] ) ) {
				$all[ $day ][ $metric ] = (int) $all[ $day ][ $metric ] + 1;
			}
			if ( count( $all ) > self::MAX_STATS_DAYS ) {
				ksort( $all );
				$all = array_slice( $all, -self::MAX_STATS_DAYS, null, true );
			}
			update_option( self::DAILY_STATS_OPTION, $all );
		}

		private function increment_failopen_audit_count() {
			if ( function_exists( 'get_option' ) && function_exists( 'update_option' ) ) {
				update_option( self::FAILOPEN_COUNT_OPT, (int) get_option( self::FAILOPEN_COUNT_OPT, 0 ) + 1 );
			}
		}

		/**
		 * Resolve white-label flag and optional custom brand for frontend widget rendering.
		 *
		 * @param array $args Rendering arguments.
		 * @return array{whitelabel: bool, brand: string}
		 */
		private function resolve_whitelabel_meta( array $args = array() ) {
			$whitelabel = ! empty( $args['whitelabel'] );
			$brand      = isset( $args['brand'] ) && is_scalar( $args['brand'] ) ? trim( (string) $args['brand'] ) : '';

			$ecosystem = class_exists( 'WPCaptcha_Interop', false ) ? WPCaptcha_Interop::get_ecosystem() : null;
			if ( null === $ecosystem && class_exists( 'WPCaptcha_Ecosystem', false ) ) {
				$ecosystem = new WPCaptcha_Ecosystem( $this->options, $this );
			}
			if ( null !== $ecosystem ) {
				$display = $ecosystem->get_display();
				if ( ! empty( $display['whitelabel'] ) ) {
					$whitelabel = true;
					if ( '' === $brand && isset( $display['brand'] ) && is_scalar( $display['brand'] ) ) {
						$candidate = trim( (string) $display['brand'] );
						if ( '' !== $candidate && WPCaptcha_Ecosystem::DEFAULT_BRAND !== $candidate ) {
							$brand = $candidate;
						}
					}
				}
			}

			return array(
				'whitelabel' => $whitelabel,
				'brand'      => $brand,
			);
		}

		private static function esc_attr_safe( $value ) {
			return function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
		}
	}
}
