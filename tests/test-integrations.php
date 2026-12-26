<?php
/**
 * Standalone zero-dependency PHP CLI test suite for WPCaptcha Wave 3 Lane 2.
 *
 * Run with: php tests/test-integrations.php
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WPCAPTCHA_VERSION', '1.0.0-test' );
define( 'WPCAPTCHA_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpcaptcha/' );

/* -------------------------------------------------------------------------
 * Minimal WordPress Runtime Stubs
 * ------------------------------------------------------------------------- */

class WP_Error {
	public $errors = array();

	public function __construct( $code = '', $message = '' ) {
		if ( '' !== $code ) {
			$this->add( $code, $message );
		}
	}

	public function add( $code, $message ) {
		$this->errors[ $code ][] = $message;
	}

	public function get_error_codes() {
		return array_keys( $this->errors );
	}

	public function get_error_message( $code = '' ) {
		if ( '' === $code ) {
			$codes = $this->get_error_codes();
			$code  = isset( $codes[0] ) ? $codes[0] : '';
		}
		return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
	}

	public function has_errors() {
		return ! empty( $this->errors );
	}
}

class WPCaptcha_Test_Die_Exception extends Exception {
	public $status = 403;
}

$GLOBALS['wp_hooks']             = array();
$GLOBALS['wp_did_actions']       = array();
$GLOBALS['wp_enqueued_scripts']  = array();
$GLOBALS['wp_enqueued_styles']   = array();
$GLOBALS['wp_options']           = array();
$GLOBALS['wp_logged_in']         = false;
$GLOBALS['wp_caps']              = array();
$GLOBALS['wc_notices']           = array();
$GLOBALS['wpcf7_tags']           = array();
$GLOBALS['mock_verify_response'] = true;
$GLOBALS['mock_render_calls']    = array();

function is_wp_error( $thing ) {
	return ( $thing instanceof WP_Error );
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wp_hooks'][ $tag ][ $priority ][] = array(
		'callback'      => $callback,
		'accepted_args' => $accepted_args,
	);
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	add_action( $tag, $callback, $priority, $accepted_args );
}

function apply_filters( $tag, $value ) {
	$args = func_get_args();
	array_shift( $args );
	if ( empty( $GLOBALS['wp_hooks'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['wp_hooks'][ $tag ] );
	foreach ( $GLOBALS['wp_hooks'][ $tag ] as $group ) {
		foreach ( $group as $entry ) {
			$args[0] = $value;
			$slice   = array_slice( $args, 0, $entry['accepted_args'] );
			$value   = call_user_func_array( $entry['callback'], $slice );
		}
	}
	return $value;
}

function do_action( $tag ) {
	$GLOBALS['wp_did_actions'][ $tag ] = isset( $GLOBALS['wp_did_actions'][ $tag ] )
		? $GLOBALS['wp_did_actions'][ $tag ] + 1
		: 1;
	$args = func_get_args();
	array_shift( $args );
	if ( empty( $GLOBALS['wp_hooks'][ $tag ] ) ) {
		return;
	}
	ksort( $GLOBALS['wp_hooks'][ $tag ] );
	foreach ( $GLOBALS['wp_hooks'][ $tag ] as $group ) {
		foreach ( $group as $entry ) {
			$slice = array_slice( $args, 0, $entry['accepted_args'] );
			call_user_func_array( $entry['callback'], $slice );
		}
	}
}

function did_action( $tag ) {
	return isset( $GLOBALS['wp_did_actions'][ $tag ] ) ? $GLOBALS['wp_did_actions'][ $tag ] : 0;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wp_options'] ) ? $GLOBALS['wp_options'][ $name ] : $default;
}

function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['wp_enqueued_scripts'][ $handle ] = array(
		'src'       => $src,
		'deps'      => $deps,
		'ver'       => $ver,
		'in_footer' => $in_footer,
	);
}

function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['wp_enqueued_styles'][ $handle ] = array(
		'src'  => $src,
		'deps' => $deps,
		'ver'  => $ver,
	);
}

function is_user_logged_in() {
	return (bool) $GLOBALS['wp_logged_in'];
}

function current_user_can( $cap ) {
	return ! empty( $GLOBALS['wp_caps'][ $cap ] );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function __( $text, $domain = 'default' ) {
	return $text;
}

function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function sanitize_text_field( $str ) {
	return trim( strip_tags( (string) $str ) );
}

function wp_die( $message = '', $title = '', $args = array() ) {
	$ex         = new WPCaptcha_Test_Die_Exception( (string) $message );
	$ex->status = isset( $args['response'] ) ? (int) $args['response'] : 403;
	throw $ex;
}

function wc_add_notice( $message, $type = 'error' ) {
	$GLOBALS['wc_notices'][] = array( 'message' => $message, 'type' => $type );
}

function wpcf7_add_form_tag( $tag, $callback, $features = array() ) {
	$GLOBALS['wpcf7_tags'][] = array(
		'tag'      => $tag,
		'callback' => $callback,
		'features' => $features,
	);
}

/* Decoupled public API stubs (simulating Lane 1 public contract) */
$GLOBALS['mock_verify_calls'] = array();
function wpcaptcha_verify_token( $token, $context = '' ) {
	$GLOBALS['mock_verify_calls'][] = array(
		'token'   => $token,
		'context' => $context,
	);
	return $GLOBALS['mock_verify_response'];
}

/* Load Integration Manager and all 5 modules */
require_once ABSPATH . 'includes/integrations/class-integration-manager.php';
require_once ABSPATH . 'includes/integrations/class-integration-wp-core.php';
require_once ABSPATH . 'includes/integrations/class-integration-woocommerce.php';
require_once ABSPATH . 'includes/integrations/class-integration-cf7.php';
require_once ABSPATH . 'includes/integrations/class-integration-wpforms.php';
require_once ABSPATH . 'includes/integrations/class-integration-elementor.php';

/* -------------------------------------------------------------------------
 * Tiny Assertion Harness
 * ------------------------------------------------------------------------- */

$passed = 0;
$failed = 0;

function assert_true( $condition, $label ) {
	global $passed, $failed;
	if ( $condition ) {
		$passed++;
		echo "[PASS] {$label}\n";
	} else {
		$failed++;
		echo "[FAIL] {$label}\n";
	}
}

function reset_env() {
	$GLOBALS['wp_hooks']             = array();
	$GLOBALS['wp_did_actions']       = array();
	$GLOBALS['wp_enqueued_scripts']  = array();
	$GLOBALS['wp_enqueued_styles']   = array();
	$GLOBALS['wp_logged_in']         = false;
	$GLOBALS['wp_caps']              = array();
	$GLOBALS['wc_notices']           = array();
	$GLOBALS['wpcf7_tags']           = array();
	$GLOBALS['mock_verify_response'] = true;
	$GLOBALS['mock_verify_calls']    = array();
	$_POST                           = array();
	$_GET                            = array();
}

/* -------------------------------------------------------------------------
 * 1. Integration Manager: defaults, lazy asset enqueue, bypass filter
 * ------------------------------------------------------------------------- */
reset_env();
$mgr = new WPCaptcha_Integration_Manager( array() );
assert_true( $mgr->is_enabled( 'wp_login' ) && $mgr->is_enabled( 'elementor' ), 'Manager enables default integrations' );
assert_true( ! $mgr->are_assets_enqueued(), 'Assets are NOT enqueued before render_widget()' );
assert_true( empty( $GLOBALS['wp_enqueued_scripts'] ), 'Zero scripts enqueued on regular pages' );

$html = $mgr->render_widget( 'wp_login' );
assert_true( strpos( $html, 'class="wpcaptcha-box"' ) !== false, 'Default box renders .wpcaptcha-box container' );
assert_true( $mgr->are_assets_enqueued(), 'Assets enqueue lazily upon render_widget()' );
assert_true( isset( $GLOBALS['wp_enqueued_scripts']['wpcaptcha-guard'] ), 'wpcaptcha-guard script enqueued' );
assert_true( empty( $GLOBALS['wp_enqueued_scripts']['wpcaptcha-guard']['deps'] ), 'wpcaptcha-guard has zero jQuery dependency' );
assert_true( isset( $GLOBALS['wp_enqueued_styles']['wpcaptcha-front'] ), 'wpcaptcha-front stylesheet enqueued' );

// Admin comment bypass & custom filter bypass
$GLOBALS['wp_logged_in']                = true;
$GLOBALS['wp_caps']['moderate_comments'] = true;
assert_true( $mgr->should_bypass( 'wp_comments' ), 'Logged-in admin bypasses comment captcha' );
assert_true( ! $mgr->should_bypass( 'wp_login' ), 'Admin does not auto-bypass login' );

add_filter( 'wpcaptcha_bypass_request', function ( $bypass, $context ) {
	return 'custom_ctx' === $context ? true : $bypass;
}, 10, 2 );
assert_true( $mgr->should_bypass( 'custom_ctx' ), 'wpcaptcha_bypass_request filter overrides bypass' );

// P0-3: Raw ?wc-api=1 query param MUST NOT bypass any form integration (as anonymous visitor)!
$GLOBALS['wp_logged_in'] = false;
$GLOBALS['wp_caps']      = array();
$_GET['wc-api']          = '1';
assert_true( ! $mgr->should_bypass( 'wp_login' ), 'P0-3: ?wc-api=1 does NOT bypass wp_login' );
assert_true( ! $mgr->should_bypass( 'wp_comments' ), 'P0-3: ?wc-api=1 does NOT bypass wp_comments' );
assert_true( ! $mgr->should_bypass( 'woocommerce_checkout' ), 'P0-3: ?wc-api=1 does NOT bypass woocommerce_checkout' );
assert_true( ! $mgr->should_bypass( 'cf7' ), 'P0-3: ?wc-api=1 does NOT bypass cf7' );
unset( $_GET['wc-api'] );

// P0-2: render_default_box() uses /v1/public/widget.js and reads *_site_key option names cleanly.
$mgr_keys = new WPCaptcha_Integration_Manager( array(
	'primary_engine'     => 'turnstile',
	'fallback_engine'    => 'wordyeah',
	'wordyeah_site_key'  => 'wy_pk_box_01',
	'turnstile_site_key' => 'ts_pk_box_02',
	'recaptcha_site_key' => 'rc_pk_box_03',
) );
$box_html = $mgr_keys->render_widget( 'wp_login' );
assert_true( strpos( $box_html, 'https://captcha.wenpai.net/v1/public/widget.js' ) !== false, 'P0-2: default box uses /v1/public/widget.js (not 404 /wordyeah-challenge.min.js)' );
assert_true( strpos( $box_html, 'data-wordyeah-sitekey="wy_pk_box_01"' ) !== false, 'P0-2: default box reads wordyeah_site_key' );
assert_true( strpos( $box_html, 'data-turnstile-sitekey="ts_pk_box_02"' ) !== false, 'P0-2: default box reads turnstile_site_key' );
assert_true( strpos( $box_html, 'data-recaptcha-sitekey="rc_pk_box_03"' ) !== false, 'P0-2: default box reads recaptcha_site_key' );

// P0-6: Admin enabled_forms toggles control runtime is_enabled() across all 8 integrations.
$mgr_forms = new WPCaptcha_Integration_Manager( array(
	'enabled_forms' => array( 'login', 'cf7' ),
) );
assert_true( $mgr_forms->is_enabled( 'wp_login' ) && $mgr_forms->is_enabled( 'login' ), 'P0-6: enabled_forms login enables wp_login' );
assert_true( ! $mgr_forms->is_enabled( 'wp_register' ), 'P0-6: unchecked register disables wp_register' );
assert_true( ! $mgr_forms->is_enabled( 'wp_lostpassword' ), 'P0-6: unchecked lostpassword disables wp_lostpassword' );
assert_true( ! $mgr_forms->is_enabled( 'wp_comments' ), 'P0-6: unchecked comment disables wp_comments' );
assert_true( ! $mgr_forms->is_enabled( 'woocommerce' ), 'P0-6: unchecked woocommerce disables woocommerce' );
assert_true( $mgr_forms->is_enabled( 'cf7' ), 'P0-6: enabled_forms cf7 enables cf7' );
assert_true( ! $mgr_forms->is_enabled( 'wpforms' ) && ! $mgr_forms->is_enabled( 'elementor' ), 'P0-6: unchecked wpforms/elementor disabled' );

$mgr_none = new WPCaptcha_Integration_Manager( array( 'enabled_forms' => array() ) );
assert_true( ! $mgr_none->is_enabled( 'wp_login' ) && ! $mgr_none->is_enabled( 'cf7' ), 'P0-6: empty enabled_forms disables all integrations' );

// P1-7 Multisite safety: manager without override reads fresh options on every call.
$GLOBALS['wp_options']['wpcaptcha_settings'] = array( 'enabled_forms' => array( 'login' ) );
$mgr_live = new WPCaptcha_Integration_Manager();
assert_true( $mgr_live->is_enabled( 'wp_login' ) && ! $mgr_live->is_enabled( 'wp_comments' ), 'P1-7 Multisite: reads blog A enabled_forms' );
$GLOBALS['wp_options']['wpcaptcha_settings'] = array( 'enabled_forms' => array( 'comment' ) );
assert_true( ! $mgr_live->is_enabled( 'wp_login' ) && $mgr_live->is_enabled( 'wp_comments' ), 'P1-7 Multisite: reflects switched blog B enabled_forms immediately' );
$GLOBALS['wp_options'] = array();

// P1-7 Token extraction respects primary_engine instead of blindly grabbing wordyeah_token.
$_POST = array(
	'wordyeah_token'         => 'stray_wy_token',
	'cf-turnstile-response'  => 'real_ts_token',
	'g-recaptcha-response'   => 'real_rc_token',
	'wpcaptcha_fallback_used' => '0',
);
$mgr_ts = new WPCaptcha_Integration_Manager( array( 'primary_engine' => 'turnstile', 'fallback_engine' => 'wordyeah' ) );
$GLOBALS['mock_verify_calls'] = array();
$mgr_ts->verify_request( 'wp_login' );
assert_true( 'real_ts_token' === $GLOBALS['mock_verify_calls'][0]['token'], 'P1-7 Token extraction picks cf-turnstile-response for Turnstile primary' );

$mgr_rc = new WPCaptcha_Integration_Manager( array( 'primary_engine' => 'recaptcha', 'fallback_engine' => 'wordyeah' ) );
$GLOBALS['mock_verify_calls'] = array();
$mgr_rc->verify_request( 'wp_login' );
assert_true( 'real_rc_token' === $GLOBALS['mock_verify_calls'][0]['token'], 'P1-7 Token extraction picks g-recaptcha-response for reCAPTCHA primary' );

$_POST['wpcaptcha_fallback_used'] = '1';
$GLOBALS['mock_verify_calls']     = array();
$mgr_ts->verify_request( 'wp_login' );
assert_true( 'stray_wy_token' === $GLOBALS['mock_verify_calls'][0]['token'], 'P1-7 Token extraction picks wordyeah_token when fallback_used=1 and fallback enabled' );
$_POST = array();

/* -------------------------------------------------------------------------
 * 2. Guard checks when third-party plugins are NOT installed
 * ------------------------------------------------------------------------- */
reset_env();
$mgr = new WPCaptcha_Integration_Manager( array() );
$mgr->init();
assert_true( ! isset( $GLOBALS['wp_hooks']['woocommerce_login_form'] ), 'WooCommerce hooks NOT registered when WooCommerce absent' );
assert_true( ! isset( $GLOBALS['wp_hooks']['wpcf7_init'] ), 'CF7 hooks NOT registered when WPCF7_VERSION undefined' );
assert_true( ! isset( $GLOBALS['wp_hooks']['wpforms_display_submit_before'] ), 'WPForms hooks NOT registered when wpforms() absent' );
assert_true( ! isset( $GLOBALS['wp_hooks']['elementor_pro/forms/validation'] ), 'Elementor validation NOT attached before elementor_pro/init' );

/* -------------------------------------------------------------------------
 * 3. WordPress Core Integration (Login, Register, Lost Password, Comments)
 * ------------------------------------------------------------------------- */
reset_env();
$mgr  = new WPCaptcha_Integration_Manager( array() );
$core = new WPCaptcha_Integration_WP_Core( $mgr );
$core->register();

assert_true( isset( $GLOBALS['wp_hooks']['authenticate'][30] ), 'WP Core registers authenticate filter at priority 30' );

// Login Fail-Open / Pass
$GLOBALS['mock_verify_response'] = true;
$user_stub = (object) array( 'ID' => 42 );
$res_ok    = apply_filters( 'authenticate', $user_stub, 'alice', 'secret' );
assert_true( $res_ok === $user_stub, 'WP Login passes when verify_token returns true (Fail-Open safe)' );

// Login Fail (P0-WPC-04: localized plain Chinese message, never raw English).
$GLOBALS['mock_verify_response'] = new WP_Error( 'invalid_token', 'Token invalid' );
$res_fail = apply_filters( 'authenticate', $user_stub, 'alice', 'secret' );
assert_true( is_wp_error( $res_fail ) && '人机验证未通过，请刷新后重试。' === $res_fail->get_error_message(), 'WP Login blocks with localized Chinese WP_Error on verification failure' );

// P0-4: Spoofing POST woocommerce-login-nonce MUST NOT bypass WP login captcha!
$_POST['woocommerce-login-nonce'] = 'forged_nonce_value';
$res_spoof_login = apply_filters( 'authenticate', $user_stub, 'alice', 'secret' );
assert_true( is_wp_error( $res_spoof_login ), 'P0-4: Spoofed POST woocommerce-login-nonce does NOT bypass WP Login' );
unset( $_POST['woocommerce-login-nonce'] );

// Registration
$reg_errors = apply_filters( 'registration_errors', new WP_Error(), 'bob', 'bob@example.com' );
assert_true( $reg_errors->has_errors(), 'WP Registration appends error on verification failure' );

// Lost Password
$lp_errors = new WP_Error();
do_action( 'lostpassword_post', $lp_errors, false );
assert_true( $lp_errors->has_errors(), 'WP Lost Password appends error on verification failure' );

// P0-4: Spoofing POST wc_reset_password without WooCommerce verification MUST NOT bypass WP Lost Password!
$_POST['wc_reset_password'] = '1';
$lp_spoof_errors = new WP_Error();
do_action( 'lostpassword_post', $lp_spoof_errors, false );
assert_true( $lp_spoof_errors->has_errors(), 'P0-4: Spoofed POST wc_reset_password does NOT bypass WP Lost Password' );
unset( $_POST['wc_reset_password'] );

// Comments
$comment_blocked = false;
try {
	apply_filters( 'preprocess_comment', array( 'comment_content' => 'Hello', 'comment_type' => 'comment' ) );
} catch ( WPCaptcha_Test_Die_Exception $e ) {
	$comment_blocked = ( 403 === $e->status );
}
assert_true( $comment_blocked, 'WP Comments calls wp_die(403) on verification failure' );

// P1-7: REST comment verification returns WP_Error cleanly (never wp_die).
$rest_comment_res = apply_filters( 'rest_preprocess_comment', array( 'comment_content' => 'REST Hi' ), new stdClass() );
assert_true( is_wp_error( $rest_comment_res ), 'P1-7: REST comment returns WP_Error instead of calling wp_die()' );

/* -------------------------------------------------------------------------
 * 4. WooCommerce Integration
 * ------------------------------------------------------------------------- */
if ( ! class_exists( 'WooCommerce' ) ) {
	class WooCommerce {}
}
reset_env();
$mgr = new WPCaptcha_Integration_Manager( array() );
$woo = new WPCaptcha_Integration_WooCommerce( $mgr );
$woo->register();

assert_true( $woo->is_active(), 'WooCommerce integration activates when WooCommerce class exists' );
$GLOBALS['mock_verify_response'] = new WP_Error( 'woo_fail', 'Woo captcha required' );

$woo_login_err = apply_filters( 'woocommerce_process_login_errors', new WP_Error(), 'u', 'p' );
assert_true( $woo_login_err->has_errors(), 'Woo Login blocks on failure' );

$woo_reg_err = apply_filters( 'woocommerce_process_registration_errors', new WP_Error(), 'u', 'p', 'e@x.com' );
assert_true( $woo_reg_err->has_errors(), 'Woo Register blocks on failure' );

$_POST['wc_reset_password'] = 'true';
$woo_lp_err = new WP_Error();
do_action( 'lostpassword_post', $woo_lp_err, false );
assert_true( $woo_lp_err->has_errors(), 'Woo Lost Password blocks on failure' );

do_action( 'woocommerce_checkout_process' );
assert_true( count( $GLOBALS['wc_notices'] ) === 1 && 'error' === $GLOBALS['wc_notices'][0]['type'], 'Woo Classic Checkout adds error notice on failure' );

// P0-4 Real WooCommerce login avoids double-verification ONLY after WooCommerce verification actually passed.
reset_env();
$mgr_wc  = new WPCaptcha_Integration_Manager( array() );
$core_wc = new WPCaptcha_Integration_WP_Core( $mgr_wc );
$woo_wc  = new WPCaptcha_Integration_WooCommerce( $mgr_wc );
$core_wc->register();
$woo_wc->register();
$GLOBALS['mock_verify_response'] = true;
$GLOBALS['mock_verify_calls']    = array();
$wc_ok_err = apply_filters( 'woocommerce_process_login_errors', new WP_Error(), 'alice', 'pw' );
assert_true( ! $wc_ok_err->has_errors() && $mgr_wc->is_flow_verified( 'login' ), 'P0-4: Passed Woo Login marks internal login flow verified' );
$user_ok = (object) array( 'ID' => 7 );
$auth_ok = apply_filters( 'authenticate', $user_ok, 'alice', 'pw' );
assert_true( $auth_ok === $user_ok && 1 === count( $GLOBALS['mock_verify_calls'] ), 'P0-4: WP Core skips double-verification after verified Woo Login' );

// P0-4 Real WooCommerce lost-password verified at priority 5 avoids double-verification in WP Core at priority 10.
$mgr_wc->reset_verified_flows();
$GLOBALS['mock_verify_calls'] = array();
$_POST['wc_reset_password']   = 'true';
$wc_lp_ok                     = new WP_Error();
do_action( 'lostpassword_post', $wc_lp_ok, false );
assert_true( ! $wc_lp_ok->has_errors() && 1 === count( $GLOBALS['mock_verify_calls'] ), 'P0-4: Woo Lost Password passes once without double-verification in WP Core' );
unset( $_POST['wc_reset_password'] );

/* -------------------------------------------------------------------------
 * 5. Contact Form 7 Integration
 * ------------------------------------------------------------------------- */
define( 'WPCF7_VERSION', '5.9.8' );
reset_env();
$mgr = new WPCaptcha_Integration_Manager( array() );
$cf7 = new WPCaptcha_Integration_CF7( $mgr );
$cf7->register();

do_action( 'wpcf7_init' );
assert_true( count( $GLOBALS['wpcf7_tags'] ) === 1, 'CF7 registers [wpcaptcha] form tag' );

$form_html = '<p><input type="text" name="your-name" /></p><p><input type="submit" value="Send" /></p>';
$injected  = apply_filters( 'wpcf7_form_elements', $form_html );
assert_true( strpos( $injected, 'wpcaptcha-box' ) !== false, 'CF7 auto-injects widget before submit button' );
assert_true( substr_count( apply_filters( 'wpcf7_form_elements', $injected ), 'wpcaptcha-box' ) === 1, 'CF7 does not double-inject widget' );

$cf7_result = new class {
	public $invalidated = array();
	public function invalidate( $tag, $msg ) {
		$this->invalidated[] = array( 'tag' => $tag, 'msg' => $msg );
	}
};
$GLOBALS['mock_verify_response'] = new WP_Error( 'cf7_err', 'CF7 captcha failed' );
apply_filters( 'wpcf7_validate', $cf7_result, array( (object) array( 'basetype' => 'wpcaptcha', 'name' => 'wpcaptcha' ) ) );
assert_true( count( $cf7_result->invalidated ) === 1, 'CF7 wpcf7_validate invalidates submission on failure' );

/* -------------------------------------------------------------------------
 * 6. WPForms Integration (including deferred wpforms_loaded race safety)
 * ------------------------------------------------------------------------- */
reset_env();
$mgr_defer = new WPCaptcha_Integration_Manager( array() );
$wpf_defer = new WPCaptcha_Integration_WPForms( $mgr_defer );
$wpf_defer->register();
assert_true( ! isset( $GLOBALS['wp_hooks']['wpforms_display_submit_before'] ), 'P1-7: WPForms defers hook attachment before wpforms_loaded' );
do_action( 'wpforms_loaded' );
assert_true( isset( $GLOBALS['wp_hooks']['wpforms_display_submit_before'] ), 'P1-7: WPForms attaches hooks cleanly on wpforms_loaded' );

$GLOBALS['mock_wpforms_instance'] = (object) array(
	'process' => (object) array( 'errors' => array() ),
);
if ( ! function_exists( 'wpforms' ) ) {
	function wpforms() {
		return $GLOBALS['mock_wpforms_instance'];
	}
}

reset_env();
$GLOBALS['mock_wpforms_instance']->process->errors = array();
$mgr     = new WPCaptcha_Integration_Manager( array() );
$wpforms = new WPCaptcha_Integration_WPForms( $mgr );
$wpforms->register();

ob_start();
do_action( 'wpforms_display_submit_before', array( 'id' => 77 ) );
$wpf_out = ob_get_clean();
assert_true( strpos( $wpf_out, 'wpcaptcha-box' ) !== false, 'WPForms renders widget before submit button' );

$GLOBALS['mock_verify_response'] = new WP_Error( 'wpf_err', 'WPForms captcha failed' );
do_action( 'wpforms_process_validate', array(), array(), array( 'id' => 77 ) );
assert_true( isset( $GLOBALS['mock_wpforms_instance']->process->errors[77]['footer'] ), 'WPForms records footer validation error on failure' );

/* -------------------------------------------------------------------------
 * 7. Elementor Pro Integration
 * ------------------------------------------------------------------------- */
reset_env();
$mgr       = new WPCaptcha_Integration_Manager( array() );
$elementor = new WPCaptcha_Integration_Elementor( $mgr );
$elementor->register();
do_action( 'elementor_pro/init' );

$form_widget = new class {
	public function get_name() { return 'form'; }
};
$el_html = '<form class="elementor-form"><div class="elementor-field-type-submit"><button type="submit">Go</button></div></form>';
$el_out  = apply_filters( 'elementor/widget/render_content', $el_html, $form_widget );
assert_true( strpos( $el_out, 'wpcaptcha-box' ) !== false, 'Elementor Pro injects widget into form widget' );

$ajax_handler = new class {
	public $errors = array();
	public function add_error_message( $msg ) { $this->errors[] = $msg; }
};
$GLOBALS['mock_verify_response'] = new WP_Error( 'el_err', 'Elementor captcha failed' );
do_action( 'elementor_pro/forms/validation', new stdClass(), $ajax_handler );
assert_true( count( $ajax_handler->errors ) === 1 && '人机验证未通过，请完成验证后重试。' === $ajax_handler->errors[0], 'Elementor Pro validation adds localized Chinese ajax error on failure' );

/* -------------------------------------------------------------------------
 * 8. Frontend Asset Size & Policy Checks
 * ------------------------------------------------------------------------- */
$js_path  = ABSPATH . 'assets/js/wpcaptcha-guard.js';
$css_path = ABSPATH . 'assets/css/wpcaptcha-front.css';
$js_code  = file_get_contents( $js_path );
$css_code = file_get_contents( $css_path );

assert_true( strlen( $js_code ) <= 12288, 'wpcaptcha-guard.js is <= 12 KB raw (' . strlen( $js_code ) . ' bytes)' );
assert_true( strlen( $css_code ) <= 1536, 'wpcaptcha-front.css is <= 1.5 KB raw (' . strlen( $css_code ) . ' bytes)' );
assert_true( strpos( $js_code, 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit' ) !== false, 'Guard JS uses official Turnstile URL' );
assert_true( strpos( $js_code, 'https://www.recaptcha.net/recaptcha/api.js?render=explicit' ) !== false, 'Guard JS uses official recaptcha.net URL' );
assert_true( strpos( $js_code, 'google.com' ) === false, 'Guard JS NEVER references google.com' );
assert_true( strpos( $js_code, 'jQuery' ) === false && strpos( $js_code, '$(' ) === false, 'Guard JS has ZERO jQuery' );
assert_true( strpos( $js_code, 'wpcaptcha:fallback' ) !== false, 'Guard JS dispatches wpcaptcha:fallback custom event' );
assert_true( strpos( $js_code, 'callback: ok' ) !== false && strpos( $js_code, '"expired-callback"' ) !== false, 'P1-6: Turnstile waits for callback and handles expired-callback' );
assert_true( strpos( $js_code, 'grecaptcha.execute' ) !== false && strpos( $js_code, 'grecaptcha.render' ) !== false, 'P1-6: reCAPTCHA supports both v3 execute and v2 render' );
assert_true( strpos( $js_code, 'inputName: "wordyeah_token"' ) !== false, 'P1-6: mountWordYeah passes inputName wordyeah_token' );
assert_true( strpos( $js_code, 'wpcf7invalid' ) !== false && strpos( $js_code, 'updated_checkout' ) !== false && strpos( $js_code, 'wpformsAjaxSubmitFailed' ) !== false && strpos( $js_code, 'elementor/popup/show' ) !== false, 'P1-6: Guard JS binds AJAX reset listeners for CF7, WooCommerce, WPForms, and Elementor' );
assert_true( strpos( $js_code, 'data-whitelabel' ) !== false && strpos( $js_code, 'opts.whitelabel = true' ) !== false && strpos( $js_code, 'data-brand' ) !== false, 'P1-WPC-09: Guard JS forwards data-whitelabel and data-brand to wordyeahChallenge.render' );
assert_true( strpos( $js_code, '"submit_success", "error"' ) === false && strpos( $js_code, '"elementor/forms/error"' ) !== false, 'P2-WPC-15: Guard JS narrows global error event to namespaced plugin events' );
preg_match_all( '/font-weight\s*:\s*([^;]+)/i', $css_code, $fw_matches );
$all_fw_400 = ! empty( $fw_matches[1] ) && count( array_filter( $fw_matches[1], function ( $v ) { return '400' !== trim( $v ); } ) ) === 0;
assert_true( $all_fw_400, 'Front CSS strictly enforces font-weight: 400' );

/* -------------------------------------------------------------------------
 * 9. Wave 3C: Canonical Semantic action Binding Across All Integrations
 * ------------------------------------------------------------------------- */
reset_env();
$mgr  = new WPCaptcha_Integration_Manager( array() );
$core = new WPCaptcha_Integration_WP_Core( $mgr );
$woo  = new WPCaptcha_Integration_WooCommerce( $mgr );
$cf7  = new WPCaptcha_Integration_CF7( $mgr );
$wpf  = new WPCaptcha_Integration_WPForms( $mgr );
$elem = new WPCaptcha_Integration_Elementor( $mgr );

$GLOBALS['mock_verify_response'] = true;

// 9.1 WordPress Core: wp_login, wp_register, wp_lostpassword, wp_comment (preserving wp_comments scene).
ob_start();
$core->render_login();
$login_html = ob_get_clean();
assert_true( strpos( $login_html, 'data-action="wp_login"' ) !== false, 'WP Login renders data-action="wp_login"' );
$GLOBALS['mock_verify_calls'] = array();
$core->verify_login( (object) array( 'ID' => 1 ), 'alice', 'pw' );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'wp_login' === $last_ctx['action'] && 'wp_login' === $last_ctx['scene'], 'WP Login verify passes action=wp_login and scene=wp_login' );

ob_start();
$core->render_register();
$reg_html = ob_get_clean();
assert_true( strpos( $reg_html, 'data-action="wp_register"' ) !== false, 'WP Register renders data-action="wp_register"' );
$GLOBALS['mock_verify_calls'] = array();
$core->verify_register( new WP_Error(), 'bob', 'bob@example.com' );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'wp_register' === $last_ctx['action'] && 'wp_register' === $last_ctx['scene'], 'WP Register verify passes action=wp_register and scene=wp_register' );

ob_start();
$core->render_lostpassword();
$lp_html = ob_get_clean();
assert_true( strpos( $lp_html, 'data-action="wp_lostpassword"' ) !== false, 'WP Lost Password renders data-action="wp_lostpassword"' );
$GLOBALS['mock_verify_calls'] = array();
$core->verify_lostpassword( new WP_Error(), false );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'wp_lostpassword' === $last_ctx['action'] && 'wp_lostpassword' === $last_ctx['scene'], 'WP Lost Password verify passes action=wp_lostpassword and scene=wp_lostpassword' );

ob_start();
$core->render_comment();
$cmt_html = ob_get_clean();
assert_true( strpos( $cmt_html, 'data-action="wp_comment"' ) !== false && strpos( $cmt_html, 'data-context="wp_comments"' ) !== false, 'WP Comment renders data-action="wp_comment" and preserves data-context="wp_comments"' );
$GLOBALS['mock_verify_calls'] = array();
$core->verify_comment( array( 'comment_content' => 'Hi', 'comment_type' => 'comment' ) );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'wp_comment' === $last_ctx['action'] && 'wp_comments' === $last_ctx['scene'], 'WP Comment verify passes action=wp_comment and preserves scene=wp_comments' );

// 9.2 WooCommerce: woo_login, woo_register, woo_lostpassword, woo_checkout.
ob_start();
$woo->render_login();
$woo_login_html = ob_get_clean();
assert_true( strpos( $woo_login_html, 'data-action="woo_login"' ) !== false, 'WooCommerce Login renders data-action="woo_login"' );
$GLOBALS['mock_verify_calls'] = array();
$woo->verify_login( new WP_Error(), 'u', 'p' );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'woo_login' === $last_ctx['action'] && 'woocommerce_login' === $last_ctx['scene'], 'WooCommerce Login verify passes action=woo_login and scene=woocommerce_login' );

ob_start();
$woo->render_register();
$woo_reg_html = ob_get_clean();
assert_true( strpos( $woo_reg_html, 'data-action="woo_register"' ) !== false, 'WooCommerce Register renders data-action="woo_register"' );
$GLOBALS['mock_verify_calls'] = array();
$woo->verify_register( new WP_Error(), 'u', 'p', 'e@example.com' );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'woo_register' === $last_ctx['action'] && 'woocommerce_register' === $last_ctx['scene'], 'WooCommerce Register verify passes action=woo_register and scene=woocommerce_register' );

ob_start();
$woo->render_lostpassword();
$woo_lp_html = ob_get_clean();
assert_true( strpos( $woo_lp_html, 'data-action="woo_lostpassword"' ) !== false, 'WooCommerce Lost Password renders data-action="woo_lostpassword"' );
$_POST['wc_reset_password']   = 'true';
$GLOBALS['mock_verify_calls'] = array();
$woo->verify_lostpassword( new WP_Error(), false );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'woo_lostpassword' === $last_ctx['action'] && 'woocommerce_lostpassword' === $last_ctx['scene'], 'WooCommerce Lost Password verify passes action=woo_lostpassword and scene=woocommerce_lostpassword' );
unset( $_POST['wc_reset_password'] );

ob_start();
$woo->render_checkout();
$woo_chk_html = ob_get_clean();
assert_true( strpos( $woo_chk_html, 'data-action="woo_checkout"' ) !== false, 'WooCommerce Checkout renders data-action="woo_checkout"' );
$GLOBALS['mock_verify_calls'] = array();
$woo->verify_checkout();
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'woo_checkout' === $last_ctx['action'] && 'woocommerce_checkout' === $last_ctx['scene'], 'WooCommerce Checkout verify passes action=woo_checkout and scene=woocommerce_checkout' );

// 9.3 Contact Form 7: cf7_submit.
$cf7_tag_html  = $cf7->render_form_tag( array( 'name' => 'wpcaptcha' ) );
$cf7_auto_html = $cf7->maybe_auto_inject( '<p><input type="submit" value="Send" /></p>' );
assert_true( strpos( $cf7_tag_html, 'data-action="cf7_submit"' ) !== false && strpos( $cf7_auto_html, 'data-action="cf7_submit"' ) !== false, 'CF7 tag and auto-inject render data-action="cf7_submit"' );
$GLOBALS['mock_verify_calls'] = array();
$cf7->verify_submission( new stdClass(), array( (object) array( 'basetype' => 'wpcaptcha', 'name' => 'wpcaptcha' ) ) );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'cf7_submit' === $last_ctx['action'] && 'cf7' === $last_ctx['scene'], 'CF7 verify passes action=cf7_submit and scene=cf7' );

// 9.4 WPForms: wpforms_submit.
ob_start();
$wpf->render_widget( array( 'id' => 88 ) );
$wpf_html = ob_get_clean();
assert_true( strpos( $wpf_html, 'data-action="wpforms_submit"' ) !== false, 'WPForms renders data-action="wpforms_submit"' );
$GLOBALS['mock_verify_calls'] = array();
$wpf->verify_submission( array(), array(), array( 'id' => 88 ) );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'wpforms_submit' === $last_ctx['action'] && 'wpforms' === $last_ctx['scene'], 'WPForms verify passes action=wpforms_submit and scene=wpforms' );

// 9.5 Elementor Forms: elementor_form.
$el_widget_stub = new class {
	public function get_name() { return 'form'; }
};
$el_inj_html = $elem->inject_widget( '<form class="elementor-form"><div class="elementor-field-type-submit"><button type="submit">Send</button></div></form>', $el_widget_stub );
assert_true( strpos( $el_inj_html, 'data-action="elementor_form"' ) !== false, 'Elementor Form renders data-action="elementor_form"' );
$GLOBALS['mock_verify_calls'] = array();
$elem->verify_submission( new stdClass(), new stdClass() );
$last_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $last_ctx ) && 'elementor_form' === $last_ctx['action'] && 'elementor' === $last_ctx['scene'], 'Elementor Form verify passes action=elementor_form and scene=elementor' );

// 9.6 Sanitization and empty-action backward compatibility in Integration Manager.
$sanitized_box = $mgr->render_widget( array( 'action' => 'wp_login"><svg/onload=1>' ) );
assert_true( strpos( $sanitized_box, 'data-action="wp_loginsvgonload1"' ) !== false, 'Integration Manager strips unsafe characters from data-action' );

$empty_box = $mgr->render_widget( '' );
assert_true( strpos( $empty_box, 'data-action=' ) === false, 'Integration Manager omits data-action when context is empty' );
$GLOBALS['mock_verify_calls'] = array();
$mgr->verify_request( '' );
$empty_ctx = $GLOBALS['mock_verify_calls'][0]['context'];
assert_true( is_array( $empty_ctx ) && ! isset( $empty_ctx['action'] ), 'Integration Manager omits action key when context is empty' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
