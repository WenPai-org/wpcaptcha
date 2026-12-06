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
	 * Plugin settings cache.
	 *
	 * @var array|null
	 */
	private $settings = null;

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
			$this->settings = $settings;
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
	 * Retrieve plugin settings.
	 *
	 * @return array
	 */
	public function get_settings() {
		if ( is_array( $this->settings ) ) {
			return $this->settings;
		}
		if ( function_exists( 'get_option' ) ) {
			$opt = get_option( 'wpcaptcha_settings', array() );
			if ( is_array( $opt ) ) {
				$this->settings = $opt;
				return $this->settings;
			}
		}
		$this->settings = array();
		return $this->settings;
	}

	/**
	 * Check whether a specific integration key is enabled.
	 *
	 * @param string $key Integration key.
	 * @return bool
	 */
	public function is_enabled( $key ) {
		$settings = $this->get_settings();
		if ( ! isset( $settings['integrations'] ) || ! is_array( $settings['integrations'] ) ) {
			return in_array( $key, self::DEFAULT_INTEGRATIONS, true );
		}

		$list = $settings['integrations'];
		if ( array_key_exists( $key, $list ) ) {
			return (bool) $list[ $key ];
		}

		if ( array_values( $list ) === $list ) {
			return in_array( $key, $list, true );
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

		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			$bypass = true;
		} elseif ( defined( 'WP_CLI' ) && WP_CLI ) {
			$bypass = true;
		} elseif ( defined( 'WC_DOING_WEBHOOK' ) && WC_DOING_WEBHOOK ) {
			$bypass = true;
		} elseif ( isset( $_GET['wc-api'] ) && '' !== $_GET['wc-api'] ) {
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
		$base_url = defined( 'WPCAPTCHA_PLUGIN_URL' )
			? rtrim( WPCAPTCHA_PLUGIN_URL, '/' ) . '/'
			: ( function_exists( 'plugins_url' ) ? rtrim( plugins_url( '../../', __FILE__ ), '/' ) . '/' : '' );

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

		$this->enqueue_assets();

		if ( function_exists( 'wpcaptcha_render_widget' ) ) {
			return (string) wpcaptcha_render_widget( $normalized );
		}

		if ( class_exists( 'WPCaptcha_Interop' ) && method_exists( 'WPCaptcha_Interop', 'get_manager' ) ) {
			$engine_mgr = WPCaptcha_Interop::get_manager();
			if ( is_object( $engine_mgr ) && method_exists( $engine_mgr, 'render_widget' ) ) {
				return (string) $engine_mgr->render_widget( $normalized );
			}
		}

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
	 * Extract a user-facing error message from a verification result.
	 *
	 * @param mixed $result Verification result.
	 * @return string
	 */
	public function get_error_message( $result ) {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			$msg = $result->get_error_message();
			if ( '' !== $msg ) {
				return $msg;
			}
		}
		return $this->get_default_error_message();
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
	 * Extract captcha token from POST payload across supported engines.
	 *
	 * @return string
	 */
	private function extract_token_from_post() {
		$fields = array(
			'wordyeah_token',
			'wordyeah-token',
			'altcha',
			'wpcaptcha_wordyeah_token',
			'cf-turnstile-response',
			'g-recaptcha-response',
			'wpcaptcha_token',
		);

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

		$primary = isset( $s['primary_engine'] ) ? (string) $s['primary_engine'] : 'wordyeah';
		$timeout = isset( $s['client_timeout_ms'] ) ? (int) $s['client_timeout_ms'] : 3500;
		if ( $timeout < 500 ) {
			$timeout = 3500;
		}

		$attrs = array(
			'class'                           => 'wpcaptcha-box',
			'data-context'                    => $scene,
			'data-primary-engine'             => $primary,
			'data-fallback-engine'            => 'wordyeah',
			'data-timeout-ms'                 => (string) $timeout,
			'data-wordyeah-widget'            => isset( $s['wordyeah_widget_url'] ) ? (string) $s['wordyeah_widget_url'] : 'https://captcha.wenpai.net/wordyeah-challenge.min.js',
			'data-wordyeah-endpoint'          => isset( $s['wordyeah_endpoint'] ) ? (string) $s['wordyeah_endpoint'] : 'https://captcha.wenpai.net/v1/public/challenge/issue',
			'data-wordyeah-fallback-endpoint' => isset( $s['wordyeah_fallback_endpoint'] ) ? (string) $s['wordyeah_fallback_endpoint'] : 'https://captcha.wuyan.org/v1/public/challenge/issue',
			'data-wordyeah-sitekey'           => isset( $s['wordyeah_sitekey'] ) ? (string) $s['wordyeah_sitekey'] : '',
			'data-turnstile-sitekey'          => isset( $s['turnstile_sitekey'] ) ? (string) $s['turnstile_sitekey'] : '',
			'data-recaptcha-sitekey'          => isset( $s['recaptcha_sitekey'] ) ? (string) $s['recaptcha_sitekey'] : '',
		);
		if ( '' !== $action ) {
			$attrs['data-action'] = $action;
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
		$msg = 'Captcha verification failed. Please complete the challenge and try again.';
		return function_exists( '__' ) ? __( $msg, 'wpcaptcha' ) : $msg;
	}
}
