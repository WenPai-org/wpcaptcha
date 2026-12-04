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
function wpcaptcha_verify_token( $token, $context = '' ) {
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

// WooCommerce webhook bypass
$_GET['wc-api'] = 'WC_Gateway_Test';
assert_true( $mgr->should_bypass( 'woocommerce_checkout' ), 'WooCommerce webhook callback bypasses captcha' );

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

// Login Fail
$GLOBALS['mock_verify_response'] = new WP_Error( 'invalid_token', 'Token invalid' );
$res_fail = apply_filters( 'authenticate', $user_stub, 'alice', 'secret' );
assert_true( is_wp_error( $res_fail ) && 'Token invalid' === $res_fail->get_error_message(), 'WP Login blocks with WP_Error on verification failure' );

// Registration
$reg_errors = apply_filters( 'registration_errors', new WP_Error(), 'bob', 'bob@example.com' );
assert_true( $reg_errors->has_errors(), 'WP Registration appends error on verification failure' );

// Lost Password
$lp_errors = new WP_Error();
do_action( 'lostpassword_post', $lp_errors, false );
assert_true( $lp_errors->has_errors(), 'WP Lost Password appends error on verification failure' );

// Comments
$comment_blocked = false;
try {
	apply_filters( 'preprocess_comment', array( 'comment_content' => 'Hello', 'comment_type' => 'comment' ) );
} catch ( WPCaptcha_Test_Die_Exception $e ) {
	$comment_blocked = ( 403 === $e->status );
}
assert_true( $comment_blocked, 'WP Comments calls wp_die(403) on verification failure' );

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
 * 6. WPForms Integration
 * ------------------------------------------------------------------------- */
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
assert_true( count( $ajax_handler->errors ) === 1 && 'Elementor captcha failed' === $ajax_handler->errors[0], 'Elementor Pro validation adds ajax error on failure' );

/* -------------------------------------------------------------------------
 * 8. Frontend Asset Size & Policy Checks
 * ------------------------------------------------------------------------- */
$js_path  = ABSPATH . 'assets/js/wpcaptcha-guard.js';
$css_path = ABSPATH . 'assets/css/wpcaptcha-front.css';
$js_code  = file_get_contents( $js_path );
$css_code = file_get_contents( $css_path );

assert_true( strlen( $js_code ) <= 6144, 'wpcaptcha-guard.js is <= 6 KB raw (' . strlen( $js_code ) . ' bytes)' );
assert_true( strlen( $css_code ) <= 1536, 'wpcaptcha-front.css is <= 1.5 KB raw (' . strlen( $css_code ) . ' bytes)' );
assert_true( strpos( $js_code, 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit' ) !== false, 'Guard JS uses official Turnstile URL' );
assert_true( strpos( $js_code, 'https://www.recaptcha.net/recaptcha/api.js?render=explicit' ) !== false, 'Guard JS uses official recaptcha.net URL' );
assert_true( strpos( $js_code, 'google.com' ) === false, 'Guard JS NEVER references google.com' );
assert_true( strpos( $js_code, 'jQuery' ) === false && strpos( $js_code, '$(' ) === false, 'Guard JS has ZERO jQuery' );
assert_true( strpos( $js_code, 'wpcaptcha:fallback' ) !== false, 'Guard JS dispatches wpcaptcha:fallback custom event' );
preg_match_all( '/font-weight\s*:\s*([^;]+)/i', $css_code, $fw_matches );
$all_fw_400 = ! empty( $fw_matches[1] ) && count( array_filter( $fw_matches[1], function ( $v ) { return '400' !== trim( $v ); } ) ) === 0;
assert_true( $all_fw_400, 'Front CSS strictly enforces font-weight: 400' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
