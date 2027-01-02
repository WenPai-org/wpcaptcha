<?php
/**
 * WPCaptcha Integration Manager.
 *
 * Coordinates form integrations, lazy frontend asset enqueuing,
 * safe request bypass filters, and decoupled engine API calls.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCaptcha_Integration_Manager {

	/**
	 * Default enabled integration keys.
	 *
	 * @var array
	 */
	const DEFAULT_INTEGRATIONS = array(
		'wp_login',
		'wp_register',
		'wp_lostpassword',
		'wp_comments',
		'woocommerce',
		'cf7',
		'wpforms',
		'elementor',
	);

	/**
	 * Canonical semantic action map keyed by integration scene/context.
	 *
	 * @var array
	 */
	const ACTION_MAP = array(
		'wp_login'                 => 'wp_login',
		'wp_register'              => 'wp_register',
		'wp_lostpassword'          => 'wp_lostpassword',
		'wp_comments'              => 'wp_comment',
		'wp_comment'               => 'wp_comment',
		'woocommerce_login'        => 'woo_login',
		'woo_login'                => 'woo_login',
		'woocommerce_register'     => 'woo_register',
		'woo_register'             => 'woo_register',
		'woocommerce_lostpassword' => 'woo_lostpassword',
		'woo_lostpassword'         => 'woo_lostpassword',
		'woocommerce_checkout'     => 'woo_checkout',
		'woo_checkout'             => 'woo_checkout',
		'cf7'                      => 'cf7_submit',
		'cf7_submit'               => 'cf7_submit',
		'wpforms'                  => 'wpforms_submit',
		'wpforms_submit'           => 'wpforms_submit',
		'elementor'                => 'elementor_form',
		'elementor_form'           => 'elementor_form',
	);

	/**
	 * Explicit settings override injected for standalone testing.
	 * When null, get_settings() reads fresh options on every call (Multisite safe).
	 *
	 * @var array|null
	 */
	private $settings_override = null;

	/**
	 * Per-request verified flow flags (e.g. 'login', 'lostpassword') set only after
	 * a primary integration (such as WooCommerce) has actually verified the request.
	 *
	 * @var array
	 */
	private $verified_flows = array();

	/**
	 * Canonical form slug aliases mapping integration keys to admin form slugs.
	 *
	 * @var array
	 */
	const FORM_SLUG_ALIASES = array(
		'wp_login'        => 'login',
		'wp_register'     => 'register',
		'wp_lostpassword' => 'lostpassword',
		'wp_comments'     => 'comment',
		'wp_comment'      => 'comment',
		'comments'        => 'comment',
	);

	/**
	 * Form contexts that overlap with standalone wordyeah-captcha-wp.
	 * Elementor Pro is intentionally excluded so WPCaptcha still protects it during coexistence.
	 *
	 * @var array
	 */
	const SIBLING_WORDYEAH_OVERLAP_SCENES = array(
		'login',
		'wp_login',
		'register',
		'wp_register',
		'lostpassword',
		'wp_lostpassword',
		'comment',
		'comments',
		'wp_comment',
		'wp_comments',
		'woocommerce',
		'woo',
		'woocommerce_login',
		'woo_login',
		'woocommerce_register',
		'woo_register',
		'woocommerce_lostpassword',
		'woo_lostpassword',
		'woocommerce_checkout',
		'woo_checkout',
		'cf7',
		'cf7_submit',
		'wpforms',
		'wpforms_submit',
	);

	/**
	 * Registered integration instances.
	 *
	 * @var array
	 */
	private $integrations = array();

	/**
	 * Whether frontend assets have been enqueued for the current request.
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Constructor.
	 *
	 * @param array|null $settings Optional injected settings for testing.
	 */
	public function __construct( $settings = null ) {
		if ( is_array( $settings ) ) {
			$this->settings_override = $settings;
		}
	}

	/**
	 * Initialize and register all active form integrations.
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		$dir = dirname( __FILE__ );

		$modules = array(
			'wp_core'     => array(
				'file'  => $dir . '/class-integration-wp-core.php',
				'class' => 'WPCaptcha_Integration_WP_Core',
			),
			'woocommerce' => array(
				'file'  => $dir . '/class-integration-woocommerce.php',
				'class' => 'WPCaptcha_Integration_WooCommerce',
			),
			'cf7'         => array(
				'file'  => $dir . '/class-integration-cf7.php',
				'class' => 'WPCaptcha_Integration_CF7',
			),
			'wpforms'     => array(
				'file'  => $dir . '/class-integration-wpforms.php',
				'class' => 'WPCaptcha_Integration_WPForms',
			),
			'elementor'   => array(
				'file'  => $dir . '/class-integration-elementor.php',
				'class' => 'WPCaptcha_Integration_Elementor',
			),
		);

		foreach ( $modules as $key => $meta ) {
			if ( ! class_exists( $meta['class'] ) && file_exists( $meta['file'] ) ) {
				require_once $meta['file'];
			}
			if ( ! class_exists( $meta['class'] ) ) {
				continue;
			}
			$instance = new $meta['class']( $this );
			if ( method_exists( $instance, 'register' ) ) {
				$instance->register();
			}
			$this->integrations[ $key ] = $instance;
		}
	}

	/**
	 * Retrieve fresh plugin settings (Multisite safe across switch_to_blog()).
	 *
	 * @return array
	 */
	public function get_settings() {
		if ( is_array( $this->settings_override ) ) {
			return $this->settings_override;
		}
		$defaults = class_exists( 'WPCaptcha_Options' ) ? WPCaptcha_Options::get_defaults() : array();
		if ( function_exists( 'get_option' ) ) {
			$opt = get_option( 'wpcaptcha_settings', array() );
			if ( is_array( $opt ) ) {
				return ! empty( $defaults ) ? array_merge( $defaults, $opt ) : $opt;
			}
		}
		return $defaults;
	}

	/**
	 * Mark an internal flow as verified for the current PHP request.
	 * Used to avoid double-verification (e.g. WooCommerce login -> wp_signon authenticate)
	 * without ever trusting spoofable POST fields.
	 *
	 * @param string $flow Flow identifier (e.g. 'login', 'lostpassword').
	 * @return void
	 */
	public function mark_flow_verified( $flow ) {
		$flow = trim( (string) $flow );
		if ( '' !== $flow ) {
			$this->verified_flows[ $flow ] = true;
		}
	}

	/**
	 * Check whether an internal flow has already been verified in this PHP request.
	 *
	 * @param string $flow Flow identifier.
	 * @return bool
	 */
	public function is_flow_verified( $flow ) {
		$flow = trim( (string) $flow );
		return '' !== $flow && ! empty( $this->verified_flows[ $flow ] );
	}

	/**
	 * Clear per-request verified flow flags (useful for deterministic unit tests).
	 *
	 * @return void
	 */
	public function reset_verified_flows() {
		$this->verified_flows = array();
	}

	/**
	 * Normalize an integration or form key to its canonical slug.
	 *
	 * @param string $key Raw integration or form key.
	 * @return string
	 */
	public static function normalize_form_key( $key ) {
		$clean = strtolower( trim( (string) $key ) );
		if ( '' === $clean ) {
			return '';
		}
		return isset( self::FORM_SLUG_ALIASES[ $clean ] ) ? self::FORM_SLUG_ALIASES[ $clean ] : $clean;
	}

	/**
	 * Check whether a specific integration key is enabled.
	 * Unifies Admin UI `enabled_forms` with legacy `integrations` option schemas.
	 *
	 * @param string $key Integration key (e.g. wp_login or login).
	 * @return bool
	 */
	public function is_enabled( $key ) {
		$settings  = $this->get_settings();
		$canonical = self::normalize_form_key( $key );

		if ( isset( $settings['enabled_forms'] ) && is_array( $settings['enabled_forms'] ) ) {
			foreach ( $settings['enabled_forms'] as $form_slug ) {
				if ( self::normalize_form_key( (string) $form_slug ) === $canonical ) {
					return true;
				}
			}
			return false;
		}

		if ( isset( $settings['integrations'] ) && is_array( $settings['integrations'] ) ) {
			$list = $settings['integrations'];
			if ( array_values( $list ) === $list ) {
				foreach ( $list as $item ) {
					if ( self::normalize_form_key( (string) $item ) === $canonical ) {
						return true;
					}
				}
				return false;
			}

			if ( array_key_exists( $key, $list ) ) {
				return (bool) $list[ $key ];
			}
			if ( array_key_exists( $canonical, $list ) ) {
				return (bool) $list[ $canonical ];
			}
			foreach ( $list as $list_key => $val ) {
				if ( self::normalize_form_key( (string) $list_key ) === $canonical ) {
					return (bool) $val;
				}
			}

			return false;
		}

		foreach ( self::DEFAULT_INTEGRATIONS as $default_key ) {
			if ( self::normalize_form_key( $default_key ) === $canonical ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sanitize a semantic action identifier (retains [a-zA-Z0-9._:-], max 64 chars).
	 *
	 * @param mixed $action Raw action string.
	 * @return string
	 */
	public static function sanitize_action_name( $action ) {
		if ( ! is_scalar( $action ) ) {
			return '';
		}

		$clean = preg_replace( '/[^a-zA-Z0-9._:-]/', '', trim( (string) $action ) );
		if ( ! is_string( $clean ) || '' === $clean ) {
			return '';
		}

		return substr( $clean, 0, 64 );
	}

	/**
	 * Normalize string or array context into a structured array preserving scene and canonical action.
	 *
	 * @param string|array $context Form context identifier or array.
	 * @param array        $args    Optional extra arguments.
	 * @return array
	 */
	public function normalize_context( $context = '', $args = array() ) {
		$extra = is_array( $args ) ? $args : array();

		if ( is_array( $context ) ) {
			$normalized = array_merge( $extra, $context );
			$raw_scene  = isset( $normalized['scene'] ) && is_scalar( $normalized['scene'] )
				? trim( (string) $normalized['scene'] )
				: '';
			$raw_action = isset( $normalized['action'] ) && is_scalar( $normalized['action'] )
				? trim( (string) $normalized['action'] )
				: '';
		} else {
			$normalized = $extra;
			$raw_scene  = is_scalar( $context ) ? trim( (string) $context ) : '';
			$raw_action = isset( $normalized['action'] ) && is_scalar( $normalized['action'] )
				? trim( (string) $normalized['action'] )
				: '';
		}

		if ( '' === $raw_action && '' !== $raw_scene ) {
			$raw_action = isset( self::ACTION_MAP[ $raw_scene ] ) ? self::ACTION_MAP[ $raw_scene ] : $raw_scene;
		}

		$clean_action = self::sanitize_action_name( $raw_action );
		if ( '' === $clean_action && '' !== $raw_scene ) {
			$mapped       = isset( self::ACTION_MAP[ $raw_scene ] ) ? self::ACTION_MAP[ $raw_scene ] : $raw_scene;
			$clean_action = self::sanitize_action_name( $mapped );
		}

		if ( '' === $raw_scene && '' !== $clean_action ) {
			$raw_scene = $clean_action;
		}

		if ( '' !== $raw_scene ) {
			$normalized['scene'] = $raw_scene;
		} else {
			unset( $normalized['scene'] );
		}

		if ( '' !== $clean_action ) {
			$normalized['action'] = $clean_action;
		} else {
			unset( $normalized['action'] );
		}

		return $normalized;
	}

	/**
	 * Check whether WPCaptcha should yield an overlapping form to standalone wordyeah-captcha-wp.
	 *
	 * Yields when standalone wordyeah-captcha-wp (WORDYEAH_CAPTCHA_VERSION) is active AND
	 * WPCaptcha's primary engine is 'wordyeah', avoiding double-widget injection and
	 * one-time wordyeah_token deadlock.
	 *
	 * @param string|array $context Form context identifier or context array.
	 * @return bool
	 */
	public function should_yield_to_sibling_wordyeah( $context = '' ) {
		$sibling_active = defined( 'WORDYEAH_CAPTCHA_VERSION' );
		if ( function_exists( 'apply_filters' ) ) {
			$sibling_active = (bool) apply_filters( 'wpcaptcha_sibling_wordyeah_active', $sibling_active );
		}
		if ( ! $sibling_active ) {
			return false;
		}

		$settings = $this->get_settings();
		$primary  = isset( $settings['primary_engine'] ) ? strtolower( trim( (string) $settings['primary_engine'] ) ) : 'wordyeah';
		if ( 'wordyeah' !== $primary ) {
			return false;
		}

		$scene_key  = '';
		$action_key = '';
		if ( is_array( $context ) ) {
			if ( isset( $context['scene'] ) && is_scalar( $context['scene'] ) ) {
				$scene_key = strtolower( trim( (string) $context['scene'] ) );
			}
			if ( isset( $context['action'] ) && is_scalar( $context['action'] ) ) {
				$action_key = strtolower( trim( (string) $context['action'] ) );
			}
		} elseif ( is_scalar( $context ) ) {
			$scene_key = strtolower( trim( (string) $context ) );
		}

		if ( '' !== $scene_key && in_array( $scene_key, self::SIBLING_WORDYEAH_OVERLAP_SCENES, true ) ) {
			return true;
		}
		if ( '' !== $action_key && in_array( $action_key, self::SIBLING_WORDYEAH_OVERLAP_SCENES, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check whether the active captcha engine has required credentials configured.
	 *
	 * @param string|array $context Optional form context.
	 * @return bool
	 */
	public function is_active_engine_configured( $context = '' ) {
		$normalized = $this->normalize_context( $context );
		if ( class_exists( 'WPCaptcha_Interop', false ) && method_exists( 'WPCaptcha_Interop', 'get_manager' ) ) {
			$engine_mgr = WPCaptcha_Interop::get_manager();
			if ( is_object( $engine_mgr ) && method_exists( $engine_mgr, 'is_active_engine_configured' ) ) {
				return (bool) $engine_mgr->is_active_engine_configured( $normalized );
			}
		}
		if ( is_array( $this->settings_override ) ) {
			return true;
		}
		$settings = $this->get_settings();
		$primary  = isset( $settings['primary_engine'] ) ? (string) $settings['primary_engine'] : 'wordyeah';
		return '' !== trim( (string) ( $settings[ $primary . '_site_key' ] ?? '' ) )
			&& '' !== trim( (string) ( $settings[ $primary . '_secret_key' ] ?? '' ) );
	}

	/**
	 * Determine if captcha checks should be bypassed for the current request.
	 *
	 * @param string|array $context Form context identifier or context array.
	 * @return bool
	 */
	public function should_bypass( $context = '' ) {
		$bypass     = false;
		$scene_key  = '';
		$action_key = '';

		if ( is_array( $context ) ) {
			if ( isset( $context['scene'] ) && is_scalar( $context['scene'] ) ) {
				$scene_key = trim( (string) $context['scene'] );
			}
			if ( isset( $context['action'] ) && is_scalar( $context['action'] ) ) {
				$action_key = trim( (string) $context['action'] );
			}
			if ( '' === $scene_key ) {
				$scene_key = $action_key;
			}
		} elseif ( is_scalar( $context ) ) {
			$scene_key = trim( (string) $context );
		}

		$login_keys = array( 'login', 'wp_login', 'woocommerce_login', 'woo_login' );

		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			$bypass = true;
		} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
			$bypass = true;
		} elseif (
			defined( 'WPCAPTCHA_DISABLE_LOGIN' ) && (bool) constant( 'WPCAPTCHA_DISABLE_LOGIN' )
			&& ( in_array( strtolower( $scene_key ), $login_keys, true ) || in_array( strtolower( $action_key ), $login_keys, true ) )
		) {
			$bypass = true;
		} elseif ( $this->should_yield_to_sibling_wordyeah( $context ) ) {
			$bypass = true;
		} elseif ( defined( 'WC_DOING_WEBHOOK' ) && WC_DOING_WEBHOOK ) {
			$bypass = true;
		} elseif (
			class_exists( 'WooCommerce', false )
			&& function_exists( 'doing_action' )
			&& ( doing_action( 'woocommerce_api_request' ) || doing_action( 'woocommerce_api_loaded' ) )
			&& ! in_array( $scene_key, array( 'wp_login', 'wp_register', 'wp_lostpassword', 'wp_comments', 'wp_comment', 'woocommerce_login', 'woocommerce_register', 'woocommerce_lostpassword', 'woocommerce_checkout', 'cf7', 'wpforms', 'elementor' ), true )
		) {
			$bypass = true;
		} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST && ( 'wp_login' === $scene_key || 'wp_login' === $action_key ) ) {
			$bypass = true;
		} elseif ( function_exists( 'did_action' ) && did_action( 'application_password_did_authenticate' ) > 0 ) {
			$bypass = true;
		} elseif (
			( in_array( $scene_key, array( 'wp_comments', 'wp_comment' ), true ) || 'wp_comment' === $action_key ) &&
			function_exists( 'is_user_logged_in' ) && is_user_logged_in() &&
			function_exists( 'current_user_can' ) && current_user_can( 'moderate_comments' )
		) {
			$bypass = true;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$bypass = (bool) apply_filters( 'wpcaptcha_bypass_request', $bypass, $scene_key );
		}

		return $bypass;
	}

	/**
	 * Enqueue frontend guard JS and CSS lazily when a protected form renders.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( $this->assets_enqueued ) {
			return;
		}
		$this->assets_enqueued = true;

		$version  = defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.0';
		$base_url = '';
		if ( defined( 'WPCAPTCHA_URL' ) && '' !== (string) WPCAPTCHA_URL ) {
			$base_url = rtrim( (string) WPCAPTCHA_URL, '/' ) . '/';
		} elseif ( defined( 'WPCAPTCHA_PLUGIN_URL' ) && '' !== (string) WPCAPTCHA_PLUGIN_URL ) {
			$base_url = rtrim( (string) WPCAPTCHA_PLUGIN_URL, '/' ) . '/';
		} elseif ( function_exists( 'plugins_url' ) ) {
			$base_url = rtrim( plugins_url( '../../', __FILE__ ), '/' ) . '/';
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
	 * Whether assets have been enqueued in this request.
	 *
	 * @return bool
	 */
	public function are_assets_enqueued() {
		return $this->assets_enqueued;
	}

	/**
	 * Render the captcha widget HTML for a given form context.
	 *
	 * @param string|array $context Form context key or structured context array.
	 * @param array        $args    Optional rendering arguments.
	 * @return string
	 */
	public function render_widget( $context = '', $args = array() ) {
		$normalized = $this->normalize_context( $context, is_array( $args ) ? $args : array() );

		if ( $this->should_bypass( $normalized ) ) {
			return '';
		}

		if ( function_exists( 'wpcaptcha_render_widget' ) ) {
			$html = (string) wpcaptcha_render_widget( $normalized );
			if ( '' !== $html ) {
				$this->enqueue_assets();
			}
			return $html;
		}

		if ( class_exists( 'WPCaptcha_Interop' ) && method_exists( 'WPCaptcha_Interop', 'get_manager' ) ) {
			$engine_mgr = WPCaptcha_Interop::get_manager();
			if ( is_object( $engine_mgr ) && method_exists( $engine_mgr, 'render_widget' ) ) {
				$html = (string) $engine_mgr->render_widget( $normalized );
				if ( '' !== $html ) {
					$this->enqueue_assets();
				}
				return $html;
			}
		}

		$this->enqueue_assets();
		return $this->render_default_box( $normalized );
	}

	/**
	 * Verify the submitted captcha token for a given form context.
	 *
	 * @param string|array $context Form context key or structured context array.
	 * @param string|null  $token   Optional explicit token.
	 * @return true|WP_Error
	 */
	public function verify_request( $context = '', $token = null ) {
		$normalized = $this->normalize_context( $context );

		if ( $this->should_bypass( $normalized ) ) {
			return true;
		}

		if ( null === $token ) {
			$token = $this->extract_token_from_post();
		}

		$result = true;

		if ( function_exists( 'wpcaptcha_verify_token' ) ) {
			$result = wpcaptcha_verify_token( $token, $normalized );
		} elseif ( class_exists( 'WPCaptcha_Interop' ) && method_exists( 'WPCaptcha_Interop', 'get_manager' ) ) {
			$engine_mgr = WPCaptcha_Interop::get_manager();
			if ( is_object( $engine_mgr ) && method_exists( $engine_mgr, 'verify_request' ) ) {
				$result = $engine_mgr->verify_request( (string) $token, $normalized );
			}
		}

		if ( true === $result ) {
			return true;
		}

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_Error(
			'wpcaptcha_verification_failed',
			$this->get_default_error_message()
		);
	}

	/**
	 * Extract a calm, localized Chinese user-facing error message from a verification result.
	 * Raw technical / English upstream error strings are never surfaced to frontend visitors.
	 *
	 * @param mixed $result Verification result.
	 * @return string
	 */
	public function get_error_message( $result ) {
		$code = '';
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			if ( method_exists( $result, 'get_error_code' ) ) {
				$code = (string) $result->get_error_code();
			} elseif ( method_exists( $result, 'get_error_codes' ) ) {
				$codes = (array) $result->get_error_codes();
				$code  = isset( $codes[0] ) ? (string) $codes[0] : '';
			}
		} elseif ( is_string( $result ) ) {
			$code = $result;
		}

		if ( class_exists( 'WPCaptcha_Engine_Manager', false ) && method_exists( 'WPCaptcha_Engine_Manager', 'localize_error_message' ) ) {
			$message = WPCaptcha_Engine_Manager::localize_error_message( $code );
		} else {
			$message = $this->map_error_code_to_message( $code );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcaptcha_frontend_error_message', $message, $code, $result );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return $filtered;
			}
		}

		return $message;
	}

	/**
	 * Standalone localized Chinese error-code whitelist mapping (used when Engine Manager is absent).
	 *
	 * @param string $code Machine error code.
	 * @return string
	 */
	private function map_error_code_to_message( $code ) {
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

		$msg = isset( $map[ $norm ] ) ? $map[ $norm ] : $this->get_default_error_message();
		return function_exists( '__' ) ? __( $msg, 'wpcaptcha' ) : $msg;
	}

	/**
	 * Get registered integration instances.
	 *
	 * @return array
	 */
	public function get_integrations() {
		return $this->integrations;
	}

	/**
	 * Extract captcha token from POST payload respecting primary_engine and verified fallback policy.
	 *
	 * @return string
	 */
	private function extract_token_from_post() {
		$settings = $this->get_settings();
		$primary  = isset( $settings['primary_engine'] ) ? strtolower( (string) $settings['primary_engine'] ) : 'wordyeah';
		$fallback = isset( $settings['fallback_engine'] ) ? strtolower( (string) $settings['fallback_engine'] ) : 'wordyeah';

		$fallback_used = ! empty( $_POST['wpcaptcha_fallback_used'] )
			&& '0' !== (string) $_POST['wpcaptcha_fallback_used'];

		$active_engine = $primary;
		if ( $fallback_used && 'wordyeah' !== $primary && 'wordyeah' === $fallback ) {
			$active_engine = 'wordyeah';
		}

		if ( 'turnstile' === $active_engine ) {
			$fields = array( 'cf-turnstile-response' );
		} elseif ( 'recaptcha' === $active_engine ) {
			$fields = array( 'g-recaptcha-response' );
		} else {
			$fields = array(
				'wordyeah_token',
				'wordyeah-token',
				'altcha',
				'wpcaptcha_wordyeah_token',
				'wpcaptcha_token',
			);
		}

		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) && '' !== trim( $_POST[ $field ] ) ) {
				$raw = function_exists( 'wp_unslash' ) ? wp_unslash( $_POST[ $field ] ) : $_POST[ $field ];
				return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw ) : trim( $raw );
			}
		}

		return '';
	}

	/**
	 * Build a decoupled .wpcaptcha-box container when Engine Manager is not yet bound.
	 *
	 * @param string|array $context Form context key or normalized context array.
	 * @return string
	 */
	private function render_default_box( $context ) {
		$s = $this->get_settings();

		$normalized = is_array( $context ) ? $context : $this->normalize_context( $context );
		$scene      = isset( $normalized['scene'] ) ? (string) $normalized['scene'] : '';
		$action     = isset( $normalized['action'] ) ? self::sanitize_action_name( $normalized['action'] ) : '';

		$primary  = isset( $s['primary_engine'] ) ? (string) $s['primary_engine'] : 'wordyeah';
		$fallback = isset( $s['fallback_engine'] ) ? (string) $s['fallback_engine'] : 'wordyeah';
		$timeout  = isset( $s['client_timeout_ms'] ) ? (int) $s['client_timeout_ms'] : 3500;
		if ( $timeout < 500 ) {
			$timeout = 3500;
		}

		$wy_sitekey = isset( $s['wordyeah_site_key'] ) ? (string) $s['wordyeah_site_key'] : ( isset( $s['wordyeah_sitekey'] ) ? (string) $s['wordyeah_sitekey'] : '' );
		$wy_secret  = isset( $s['wordyeah_secret_key'] ) ? (string) $s['wordyeah_secret_key'] : '';
		if ( 'wordyeah' === $fallback && ( '' === trim( $wy_sitekey ) || '' === trim( $wy_secret ) ) ) {
			$fallback = 'none';
		}
		$ts_sitekey = isset( $s['turnstile_site_key'] ) ? (string) $s['turnstile_site_key'] : ( isset( $s['turnstile_sitekey'] ) ? (string) $s['turnstile_sitekey'] : '' );
		$rc_sitekey = isset( $s['recaptcha_site_key'] ) ? (string) $s['recaptcha_site_key'] : ( isset( $s['recaptcha_sitekey'] ) ? (string) $s['recaptcha_sitekey'] : '' );

		$active_sitekey = $wy_sitekey;
		if ( 'turnstile' === $primary ) {
			$active_sitekey = $ts_sitekey;
		} elseif ( 'recaptcha' === $primary ) {
			$active_sitekey = $rc_sitekey;
		}

		$use_cn    = array_key_exists( 'recaptcha_use_cn_mirror', $s ) ? (bool) $s['recaptcha_use_cn_mirror'] : true;
		$rc_script = $use_cn ? 'https://www.recaptcha.net/recaptcha/api.js' : 'https://www.google.com/recaptcha/api.js';
		$rc_mode   = isset( $s['recaptcha_mode'] ) ? (string) $s['recaptcha_mode'] : 'v3';

		$local_widget = '';
		$plugin_dir   = defined( 'WPCAPTCHA_DIR' ) ? rtrim( WPCAPTCHA_DIR, '/\\' ) . '/' : dirname( dirname( __DIR__ ) ) . '/';
		if ( file_exists( $plugin_dir . 'assets/js/wordyeah-challenge.min.js' ) ) {
			$base_url = '';
			if ( defined( 'WPCAPTCHA_URL' ) && '' !== (string) WPCAPTCHA_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_URL, '/' ) . '/';
			} elseif ( defined( 'WPCAPTCHA_PLUGIN_URL' ) && '' !== (string) WPCAPTCHA_PLUGIN_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_PLUGIN_URL, '/' ) . '/';
			} elseif ( function_exists( 'plugins_url' ) ) {
				$base_url = rtrim( plugins_url( '../../', __FILE__ ), '/' ) . '/';
			}
			if ( '' !== $base_url ) {
				$local_widget = $base_url . 'assets/js/wordyeah-challenge.min.js';
			}
		}

		$attrs = array(
			'class'                           => 'wpcaptcha-box',
			'data-context'                    => $scene,
			'data-engine'                     => $primary,
			'data-primary-engine'             => $primary,
			'data-fallback-engine'            => $fallback,
			'data-fallback'                   => $fallback,
			'data-sitekey'                    => $active_sitekey,
			'data-timeout-ms'                 => (string) $timeout,
			'data-wordyeah-widget'            => isset( $s['wordyeah_widget_url'] ) && '' !== (string) $s['wordyeah_widget_url'] ? (string) $s['wordyeah_widget_url'] : 'https://captcha.wenpai.net/v1/public/widget.js',
			'data-wordyeah-fallback-widget'   => isset( $s['wordyeah_fallback_widget_url'] ) && '' !== (string) $s['wordyeah_fallback_widget_url'] ? (string) $s['wordyeah_fallback_widget_url'] : 'https://captcha.wuyan.org/v1/public/widget.js',
			'data-wordyeah-endpoint'          => isset( $s['wordyeah_endpoint'] ) && '' !== (string) $s['wordyeah_endpoint'] ? (string) $s['wordyeah_endpoint'] : 'https://captcha.wenpai.net/v1/public/challenge/issue',
			'data-wordyeah-fallback-endpoint' => isset( $s['wordyeah_fallback_endpoint'] ) && '' !== (string) $s['wordyeah_fallback_endpoint'] ? (string) $s['wordyeah_fallback_endpoint'] : 'https://captcha.wuyan.org/v1/public/challenge/issue',
			'data-wordyeah-sitekey'           => $wy_sitekey,
			'data-turnstile-sitekey'          => $ts_sitekey,
			'data-recaptcha-sitekey'          => $rc_sitekey,
			'data-recaptcha-script-url'       => $rc_script,
			'data-recaptcha-mode'             => $rc_mode,
		);
		if ( '' !== $local_widget ) {
			$attrs['data-wordyeah-local-widget'] = $local_widget;
		}
		if ( '' !== $action ) {
			$attrs['data-action'] = $action;
		}
		if ( class_exists( 'WPCaptcha_Interop', false ) && method_exists( 'WPCaptcha_Interop', 'get_ecosystem' ) ) {
			$eco = WPCaptcha_Interop::get_ecosystem();
			if ( is_object( $eco ) && method_exists( $eco, 'get_display' ) ) {
				$disp = $eco->get_display();
				if ( ! empty( $disp['whitelabel'] ) ) {
					$attrs['data-whitelabel'] = 'true';
					$brand_val                = isset( $disp['brand'] ) && is_scalar( $disp['brand'] ) ? trim( (string) $disp['brand'] ) : '';
					if ( '' !== $brand_val && WPCaptcha_Ecosystem::DEFAULT_BRAND !== $brand_val ) {
						$attrs['data-brand'] = $brand_val;
					}
				}
			}
		}

		$parts = array();
		foreach ( $attrs as $k => $v ) {
			$escaped = function_exists( 'esc_attr' ) ? esc_attr( $v ) : htmlspecialchars( $v, ENT_QUOTES, 'UTF-8' );
			$parts[] = $k . '="' . $escaped . '"';
		}

		$ctx_esc = function_exists( 'esc_attr' ) ? esc_attr( $scene ) : htmlspecialchars( $scene, ENT_QUOTES, 'UTF-8' );

		return '<div ' . implode( ' ', $parts ) . '>'
			. '<div class="wpcaptcha-slot" aria-live="polite"></div>'
			. '<input type="hidden" name="wpcaptcha_fallback_used" value="0" />'
			. '<input type="hidden" name="wpcaptcha_context" value="' . $ctx_esc . '" />'
			. '</div>';
	}

	/**
	 * Default localized error message.
	 *
	 * @return string
	 */
	private function get_default_error_message() {
		$msg = '人机验证未通过，请完成验证后重试。';
		return function_exists( '__' ) ? __( $msg, 'wpcaptcha' ) : $msg;
	}
}
