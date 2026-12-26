<?php
/**
 * Standalone PHP 7.4+ verification suite for Decision 2 P0/P1 remediations:
 * - [P0-WPC-01] Zero-key anti-lockout fail-open + admin-only warning banner + WPCAPTCHA_DISABLE_LOGIN escape hatch
 * - [P0-WPC-02] True coexistence yield with wordyeah-captcha-wp (WORDYEAH_CAPTCHA_VERSION)
 * - [P0-WPC-04] Localized plain Chinese frontend verification error messages
 * - [P1-WPC-06/07/09/10/11] Overview secret check + external/fallback status, real circuit_breaker_enabled + 1-10 clamp,
 *   white-label widget data-whitelabel/data-brand propagation, keep_data_on_uninstall toggle, and wp_date() timestamps.
 *
 * Run: php tests/test-p0-remediation.php
 *
 * @package WPCaptcha
 */

$mode = isset( $argv[1] ) ? (string) $argv[1] : 'main';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
define( 'WPCAPTCHA_TESTING', true );

if ( 'escape_hatch' === $mode ) {
	define( 'WPCAPTCHA_DISABLE_LOGIN', true );
} elseif ( 'coexistence' === $mode ) {
	define( 'WORDYEAH_CAPTCHA_VERSION', '0.3.0' );
}

$GLOBALS['wpc_rem_options']    = array();
$GLOBALS['wpc_rem_transients'] = array();
$GLOBALS['wpc_rem_filters']    = array();
$GLOBALS['wpc_rem_actions']    = array();
$GLOBALS['wpc_rem_http_log']   = array();
$GLOBALS['wpc_rem_http_fn']    = null;
$GLOBALS['wpc_rem_styles']     = array();
$GLOBALS['wpc_rem_scripts']    = array();
$GLOBALS['wpc_rem_can_manage'] = true;

class WP_Error {
	private $code;
	private $message;
	private $data;
	public $errors = array();

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
		if ( '' !== $this->code ) {
			$this->errors[ $this->code ][] = $this->message;
		}
	}
	public function add( $code, $message ) {
		$this->errors[ (string) $code ][] = (string) $message;
		if ( '' === $this->code ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
		}
	}
	public function get_error_code() { return $this->code; }
	public function get_error_codes() { return array_keys( $this->errors ); }
	public function get_error_message( $code = '' ) {
		if ( '' !== $code && isset( $this->errors[ $code ][0] ) ) {
			return $this->errors[ $code ][0];
		}
		return $this->message;
	}
	public function get_error_data() { return $this->data; }
	public function has_errors() { return ! empty( $this->errors ); }
}

class WPCaptcha_Rem_Die_Exception extends Exception {
	public $title = '';
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function is_admin() { return true; }
function is_network_admin() { return false; }
function is_multisite() { return false; }
function get_current_user_id() { return 1; }
function current_user_can( $cap ) { return 'manage_options' === $cap && ! empty( $GLOBALS['wpc_rem_can_manage'] ); }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['wpc_rem_options'] ) ? $GLOBALS['wpc_rem_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['wpc_rem_options'][ $name ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wpc_rem_transients'][ $key ] ); return true; }
function set_transient( $key, $value, $exp = 0 ) { $GLOBALS['wpc_rem_transients'][ $key ] = array( 'value' => $value, 'expires' => $exp > 0 ? time() + (int) $exp : 0 ); return true; }
function get_transient( $key ) {
	if ( ! array_key_exists( $key, $GLOBALS['wpc_rem_transients'] ) ) {
		return false;
	}
	$e = $GLOBALS['wpc_rem_transients'][ $key ];
	if ( $e['expires'] > 0 && $e['expires'] < time() ) {
		unset( $GLOBALS['wpc_rem_transients'][ $key ] );
		return false;
	}
	return $e['value'];
}
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function __( $t, $domain = 'default' ) { unset( $domain ); return (string) $t; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sanitize_key( $k ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_html_class( $c ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $c ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function checked( $c, $cur = true, $echo = true ) { $r = (string) $c === (string) $cur ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function disabled( $d, $cur = true, $echo = true ) { $r = (string) $d === (string) $cur ? ' disabled="disabled"' : ''; if ( $echo ) { echo $r; } return $r; }
function selected( $s, $cur = true, $echo = true ) { $r = (string) $s === (string) $cur ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function wp_kses( $s, $a = array() ) { unset( $a ); return (string) $s; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }
function wp_create_nonce( $a = -1 ) { return 'nonce_' . md5( (string) $a ); }
function wp_verify_nonce( $n, $a = -1 ) { return hash_equals( wp_create_nonce( $a ), (string) $n ) ? 1 : false; }
function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $d = true ) { unset( $r ); $o = '<input type="hidden" name="' . esc_attr( $n ) . '" value="' . esc_attr( wp_create_nonce( $a ) ) . '">'; if ( $d ) { echo $o; } return $o; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $p, '/' ); }
function plugins_url( $p = '', $f = '' ) { unset( $f ); return 'https://example.test/wp-content/plugins/wpcaptcha/' . ltrim( (string) $p, '/' ); }
function plugin_dir_url( $f ) { unset( $f ); return 'https://example.test/wp-content/plugins/wpcaptcha/'; }
function add_query_arg( $a, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . http_build_query( $a ); }
function wp_register_style( $h, $s, $d = array(), $v = false ) { $GLOBALS['wpc_rem_styles'][ $h ] = array( 'src' => $s, 'enqueued' => false ); }
function wp_enqueue_style( $h, $s = '', $d = array(), $v = false ) { $GLOBALS['wpc_rem_styles'][ $h ] = array( 'src' => $s, 'enqueued' => true ); }
function wp_register_script( $h, $s, $d = array(), $v = false, $f = false ) { $GLOBALS['wpc_rem_scripts'][ $h ] = array( 'src' => $s, 'enqueued' => false ); }
function wp_enqueue_script( $h, $s = '', $d = array(), $v = false, $f = false ) { $GLOBALS['wpc_rem_scripts'][ $h ] = array( 'src' => $s, 'enqueued' => true ); }
function wp_salt( $s = 'auth' ) { return 'rem-test-salt-' . $s; }
function wp_date( $format, $ts = null ) { unset( $ts ); return gmdate( $format ) . ' CST'; }
function wp_die( $msg = '', $title = '', $args = array() ) { unset( $args ); $e = new WPCaptcha_Rem_Die_Exception( (string) $msg ); $e->title = (string) $title; throw $e; }
function add_action( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['wpc_rem_actions'][ $tag ][] = array( 'cb' => $cb, 'args' => (int) $args ); }
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['wpc_rem_filters'][ $tag ][] = array( 'cb' => $cb, 'args' => (int) $args ); }
function remove_all_filters( $tag ) { unset( $GLOBALS['wpc_rem_filters'][ $tag ] ); }
function do_action( $tag ) { $GLOBALS['wpc_rem_actions']['__fired'][] = $tag; }
function apply_filters( $tag, $value ) {
	if ( empty( $GLOBALS['wpc_rem_filters'][ $tag ] ) ) {
		return $value;
	}
	$args = func_get_args();
	array_shift( $args );
	foreach ( $GLOBALS['wpc_rem_filters'][ $tag ] as $entry ) {
		if ( is_callable( $entry['cb'] ) ) {
			$args[0] = call_user_func_array( $entry['cb'], array_slice( $args, 0, max( 1, (int) $entry['args'] ) ) );
		}
	}
	return $args[0];
}
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wpc_rem_http_log'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	return is_callable( $GLOBALS['wpc_rem_http_fn'] ) ? call_user_func( $GLOBALS['wpc_rem_http_fn'], 'GET', $url, $args ) : array( 'response' => array( 'code' => 200 ), 'body' => 'ok' );
}
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['wpc_rem_http_log'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	return is_callable( $GLOBALS['wpc_rem_http_fn'] ) ? call_user_func( $GLOBALS['wpc_rem_http_fn'], 'POST', $url, $args ) : new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
}

require_once dirname( __DIR__ ) . '/wpcaptcha.php';
wenpai_admin_ui_boot();
wenpai_admin_ui_complete();

$plugin = WPCaptcha_Plugin::instance();
$admin  = $plugin->admin;
$mgr    = $plugin->integration_manager;
$core   = new WPCaptcha_Integration_WP_Core( $mgr );
$woo    = new WPCaptcha_Integration_WooCommerce( $mgr );
$cf7    = new WPCaptcha_Integration_CF7( $mgr );
$wpf    = new WPCaptcha_Integration_WPForms( $mgr );
$elem   = new WPCaptcha_Integration_Elementor( $mgr );

$passed = 0;
$failed = 0;
$check  = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		echo "[FAIL] {$label}\n";
	}
};

$render_tab = static function ( $tab ) use ( $admin ) {
	ob_start();
	$admin->render_page( $tab );
	return (string) ob_get_clean();
};

// -----------------------------------------------------------------------------
// Subprocess mode 1: WPCAPTCHA_DISABLE_LOGIN escape hatch
// -----------------------------------------------------------------------------
if ( 'escape_hatch' === $mode ) {
	$plugin->options->update( array(
		'primary_engine'      => 'wordyeah',
		'wordyeah_site_key'   => 'wy_site_escape_01',
		'wordyeah_secret_key' => 'wy_secret_escape_01',
		'enabled_forms'       => array( 'login', 'register', 'lostpassword', 'comment', 'woocommerce' ),
	) );
	$user_stub = (object) array( 'ID' => 1 );

	$check( true === $plugin->engine_manager->verify_request( '', array( 'scene' => 'wp_login' ) ), 'REM-ESC.1 WPCAPTCHA_DISABLE_LOGIN bypasses Engine_Manager::verify_request on wp_login' );
	$check( $user_stub === $core->verify_login( $user_stub, 'admin', 'pw' ), 'REM-ESC.2 WPCAPTCHA_DISABLE_LOGIN bypasses WP Core login verification' );
	ob_start();
	$core->render_login();
	$check( '' === (string) ob_get_clean(), 'REM-ESC.3 WPCAPTCHA_DISABLE_LOGIN skips rendering widget on wp-login.php' );

	$woo_err = $woo->verify_login( new WP_Error(), 'admin', 'pw' );
	$check( ! $woo_err->has_errors(), 'REM-ESC.4 WPCAPTCHA_DISABLE_LOGIN bypasses WooCommerce login verification' );

	// Non-login forms stay protected when credentials are configured.
	$reg_err = $core->verify_register( new WP_Error(), 'newuser', 'new@example.test' );
	$check( $reg_err->has_errors() && '请先完成人机验证再提交。' === $reg_err->get_error_message(), 'REM-ESC.5 Non-login registration stays enforced with Chinese error' );

	// Overview, Help, and Tools surface WPCAPTCHA_DISABLE_LOGIN clearly.
	$ov_html   = $render_tab( 'overview' );
	$help_html = $render_tab( 'help' );
	$tool_html = $render_tab( 'tools' );
	$check( false !== strpos( $ov_html, 'WPCAPTCHA_DISABLE_LOGIN' ), 'REM-ESC.6 Overview warns when WPCAPTCHA_DISABLE_LOGIN is active' );
	$check( false !== strpos( $help_html, 'WPCAPTCHA_DISABLE_LOGIN' ), 'REM-ESC.7 Help documents WPCAPTCHA_DISABLE_LOGIN escape constant' );
	$check( false !== strpos( $tool_html, 'WPCAPTCHA_DISABLE_LOGIN' ) && false !== strpos( $tool_html, '已生效' ), 'REM-ESC.8 Diagnostics displays active WPCAPTCHA_DISABLE_LOGIN escape hatch' );

	echo "\nSummary: {$passed} passed, {$failed} failed.\n";
	exit( $failed > 0 ? 1 : 0 );
}

// -----------------------------------------------------------------------------
// Subprocess mode 2: Coexistence yield with wordyeah-captcha-wp
// -----------------------------------------------------------------------------
if ( 'coexistence' === $mode ) {
	$plugin->options->update( array(
		'primary_engine'       => 'wordyeah',
		'wordyeah_site_key'    => 'wy_site_coex_01',
		'wordyeah_secret_key'  => 'wy_secret_coex_01',
		'turnstile_site_key'   => 'ts_site_coex_01',
		'turnstile_secret_key' => 'ts_secret_coex_01',
		'enabled_forms'        => array( 'login', 'register', 'lostpassword', 'comment', 'woocommerce', 'cf7', 'wpforms', 'elementor' ),
	) );

	$overlap_scenes = array( 'wp_login', 'wp_register', 'wp_lostpassword', 'wp_comments', 'woocommerce_login', 'woocommerce_register', 'woocommerce_lostpassword', 'woocommerce_checkout', 'cf7', 'wpforms' );
	foreach ( $overlap_scenes as $scene ) {
		$check( '' === $mgr->render_widget( $scene ), "REM-COEX.render.{$scene} yields (skips rendering) when WORDYEAH_CAPTCHA_VERSION is active + primary=wordyeah" );
		$check( true === $mgr->verify_request( $scene ), "REM-COEX.verify.{$scene} yields (skips blocking) when WORDYEAH_CAPTCHA_VERSION is active + primary=wordyeah" );
	}

	// Non-overlapping Elementor Pro still renders and verifies!
	$el_box = $mgr->render_widget( array( 'scene' => 'elementor', 'action' => 'elementor_form' ) );
	$check( false !== strpos( $el_box, 'wpcaptcha-box' ), 'REM-COEX.elem.1 Elementor Pro still renders widget during WordYeah coexistence' );
	$el_ver = $mgr->verify_request( array( 'scene' => 'elementor', 'action' => 'elementor_form' ) );
	$check( is_wp_error( $el_ver ), 'REM-COEX.elem.2 Elementor Pro still verifies during WordYeah coexistence' );

	// Overview shows honest coexistence yield message.
	$ov_coex = $render_tab( 'overview' );
	$check( false !== strpos( $ov_coex, '已检测到独立无言验证插件并自动暂停重叠表单挂载，避免双框冲突' ), 'REM-COEX.ui.1 Overview displays honest coexistence yield status text' );

	// Switching primary engine to Turnstile stops yielding overlapping forms.
	$plugin->options->update( array( 'primary_engine' => 'turnstile' ) );
	$ts_login_box = $mgr->render_widget( 'wp_login' );
	$check( false !== strpos( $ts_login_box, 'data-engine="turnstile"' ), 'REM-COEX.ts.1 Switching primary to Turnstile resumes login widget rendering' );
	$check( is_wp_error( $mgr->verify_request( 'wp_login' ) ), 'REM-COEX.ts.2 Switching primary to Turnstile enforces login verification' );

	echo "\nSummary: {$passed} passed, {$failed} failed.\n";
	exit( $failed > 0 ? 1 : 0 );
}

// -----------------------------------------------------------------------------
// Main mode: P0-WPC-01 zero-key fail-open, P0-WPC-04 Chinese errors, P1 fixes + subprocesses
// -----------------------------------------------------------------------------

// 1. [P0-WPC-01] Zero-key default install fails open safely on all forms + admin-only notice.
$user_stub = (object) array( 'ID' => 7 );
$check( true === $plugin->engine_manager->verify_request( '', array( 'scene' => 'wp_login' ) ), 'REM1.1 Zero-key Engine_Manager::verify_request fails open on wp_login' );
$check( $user_stub === $core->verify_login( $user_stub, 'admin', 'secret' ), 'REM1.2 Zero-key WP Core login never locks out admin' );
$reg_zero = $core->verify_register( new WP_Error(), 'u', 'u@example.test' );
$check( ! $reg_zero->has_errors(), 'REM1.3 Zero-key WP Core register fails open safely' );
$lp_zero = new WP_Error();
$core->verify_lostpassword( $lp_zero, false );
$check( ! $lp_zero->has_errors(), 'REM1.4 Zero-key WP Core lostpassword fails open safely' );
$cmt_zero = $core->verify_comment( array( 'comment_content' => 'hi', 'comment_type' => 'comment' ) );
$check( is_array( $cmt_zero ) && 'hi' === $cmt_zero['comment_content'], 'REM1.5 Zero-key WP Core comment fails open safely' );
$check( '' === $mgr->render_widget( 'wp_login' ), 'REM1.6 Zero-key render_widget returns empty string (no broken box)' );
$check( empty( $GLOBALS['wpc_rem_scripts']['wpcaptcha-guard'] ), 'REM1.7 Zero-key skips enqueuing frontend guard script' );

// Partial credentials (sitekey set, secret missing) also fail open AND Overview marks unconfigured (P1-WPC-06).
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_only_no_secret',
	'wordyeah_secret_key' => '',
) );
$check( true === $plugin->engine_manager->verify_request( '', array( 'scene' => 'wp_login' ) ), 'REM1.8 Sitekey-only (missing secret) still fails open safely' );
$ov_partial = $render_tab( 'overview' );
$check( false !== strpos( $ov_partial, '尚未配置验证码站点密钥' ), 'REM1.9 Overview is_primary_unconfigured catches missing secret (P1-WPC-06)' );

// Admin-only setup warning banner outside plugin page.
unset( $_GET['page'] );
ob_start();
$admin->render_setup_admin_notice();
$notice_admin = (string) ob_get_clean();
$check( false !== strpos( $notice_admin, 'notice-warning' ) && false !== strpos( $notice_admin, '自动放行' ), 'REM1.10 Admin-only setup warning banner renders for manage_options users' );

$GLOBALS['wpc_rem_can_manage'] = false;
ob_start();
$admin->render_setup_admin_notice();
$notice_guest = (string) ob_get_clean();
$GLOBALS['wpc_rem_can_manage'] = true;
$check( '' === $notice_guest, 'REM1.11 Setup warning banner is hidden from non-admin users' );

// 2. [P0-WPC-04] Localized Chinese frontend errors across ALL error codes + comment wp_die title.
$error_cases = array(
	'missing_token'            => '请先完成人机验证再提交。',
	'wpcaptcha_missing_token'  => '请先完成人机验证再提交。',
	'wpcaptcha_l1_too_fast'    => '提交过快，请稍候再试。',
	'upstream_unavailable'     => '验证服务暂时繁忙，请刷新重试。',
	'wpcaptcha_upstream_5xx'   => '验证服务暂时繁忙，请刷新重试。',
	'wpcaptcha_l1_invalid_nonce' => '验证会话已过期，请刷新页面后重试。',
	'wpcaptcha_l1_honeypot'    => '系统检测到异常提交，请刷新页面后重试。',
	'wpcaptcha_low_score'      => '当前提交未通过安全评估，请刷新后重试。',
	'unknown_english_err'      => '人机验证未通过，请完成验证后重试。',
);
foreach ( $error_cases as $err_code => $expected_zh ) {
	$got = $mgr->get_error_message( new WP_Error( $err_code, 'Raw English upstream HTTP 502 error' ) );
	$check( $expected_zh === $got && false === stripos( $got, 'HTTP 502' ), "REM2.{$err_code} localizes cleanly to Chinese" );
}

// Comment wp_die title is localized Chinese.
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_err_01',
	'wordyeah_secret_key' => 'wy_secret_err_01',
) );
$die_title = '';
$die_msg   = '';
try {
	$core->verify_comment( array( 'comment_content' => 'test', 'comment_type' => 'comment' ) );
} catch ( WPCaptcha_Rem_Die_Exception $ex ) {
	$die_title = $ex->title;
	$die_msg   = $ex->getMessage();
}
$check( '评论验证未通过' === $die_title && '请先完成人机验证再提交。' === $die_msg, 'REM2.comment wp_die title and body are localized Chinese' );

// 3. [P1-WPC-06] Overview honest status when primary is Turnstile and fallback is off.
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'fallback_engine'      => 'none',
	'turnstile_site_key'   => 'ts_site_honest',
	'turnstile_secret_key' => 'ts_secret_honest',
) );
$ov_ts_nofb = $render_tab( 'overview' );
$check( false !== strpos( $ov_ts_nofb, '兜底未开启' ) && false === strpos( $ov_ts_nofb, '双活就绪' ), 'REM3.1 Overview shows 兜底未开启 (never lies 双活就绪) for Turnstile with fallback=none' );

// 4. [P1-WPC-07] Real circuit_breaker_enabled boolean + 1..10 threshold clamping.
$plugin->options->update( array(
	'circuit_breaker_enabled'   => false,
	'circuit_breaker_threshold' => 15,
) );
$check( false === $plugin->options->get( 'circuit_breaker_enabled' ), 'REM4.1 circuit_breaker_enabled persists as boolean false' );
$check( 10 === $plugin->options->get( 'circuit_breaker_threshold' ), 'REM4.2 circuit_breaker_threshold clamps 15 -> 10' );
for ( $i = 0; $i < 5; $i++ ) {
	$plugin->engine_manager->record_engine_failure( 'turnstile', 'upstream_timeout' );
}
$check( false === $plugin->engine_manager->is_circuit_open( 'turnstile' ), 'REM4.3 Disabled circuit breaker never opens after 5 failures' );

// 5. [P1-WPC-09] White-label data-whitelabel / data-brand propagated to .wpcaptcha-box.
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_wl_01',
	'wordyeah_secret_key' => 'wy_secret_wl_01',
) );
add_filter(
	'wenpai_plugin_display',
	function ( $display ) {
		$display['whitelabel'] = true;
		$display['brand']      = '企业盾牌';
		return $display;
	},
	10,
	1
);
$wl_widget = wpcaptcha_render_widget( array( 'scene' => 'wp_login' ) );
$check( false !== strpos( $wl_widget, 'data-whitelabel="true"' ) && false !== strpos( $wl_widget, 'data-brand="企业盾牌"' ), 'REM5.1 White-label injects data-whitelabel and data-brand on .wpcaptcha-box' );
remove_all_filters( 'wenpai_plugin_display' );

// 6. [P1-WPC-10/11] keep_data_on_uninstall toggle & wp_date() probe timestamp.
$tools_save = $admin->handle_post_actions( array(
	'wpcaptcha_action'       => 'wpcaptcha_save_tools',
	'_wpnonce'               => wp_create_nonce( 'wpcaptcha_save_tools' ),
	'keep_data_on_uninstall' => '1',
) );
$check( true === $tools_save['ok'] && true === $plugin->options->get( 'keep_data_on_uninstall' ), 'REM6.1 Tools keep_data_on_uninstall toggle saves true cleanly' );
$probe_wpdate = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
$check( false !== strpos( (string) $probe_wpdate['probe']['checked_at'], 'CST' ), 'REM6.2 Node probe timestamp uses wp_date() when available' );

// 7. Execute isolated subprocess tests for constant-guarded modes (WPCAPTCHA_DISABLE_LOGIN & WORDYEAH_CAPTCHA_VERSION).
$php_bin = defined( 'PHP_BINARY' ) && '' !== PHP_BINARY ? PHP_BINARY : 'php';
foreach ( array( 'escape_hatch', 'coexistence' ) as $sub_mode ) {
	$sub_out  = array();
	$sub_code = 0;
	exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $sub_mode ) . ' 2>&1', $sub_out, $sub_code );
	$sub_found = false;
	foreach ( $sub_out as $line ) {
		if ( preg_match( '/^Summary:\s*(\d+)\s+passed,\s*(\d+)\s+failed\./', $line, $m ) ) {
			$passed   += (int) $m[1];
			$failed   += (int) $m[2];
			$sub_found = true;
			continue;
		}
		if ( '' !== trim( $line ) ) {
			echo $line . "\n";
		}
	}
	if ( 0 !== $sub_code && ! $sub_found ) {
		++$failed;
		echo "[FAIL] Subprocess {$sub_mode} exited non-zero\n";
	}
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
