<?php
/**
 * Regression test suite for 2027-01-02 release audit P0/P1 remediations:
 * - P0-WPC-A: Unconfigured default WordYeah fallback does not emit fallback=wordyeah or lock out wp-login.php
 * - P0-WPC-B: Login empty token triggers 2s cached upstream health probe -> circuit breaker + Fail-Open L1
 * - P1-WPC-1: Misconfigured secret key sets config alert and degrades to Fail-Open L1 on login
 * - P1-WPC-2: Fail-Open L1 enforces anti-replay jti and never skips WP nonce after 24h
 * - P1-WPC-3: Turnstile/reCAPTCHA-only site ignores spoofed X-WordYeah-Agent-Pass / RFC 9421 headers
 *
 * Run: php tests/test-release-audit-20270102.php
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
define( 'WPCAPTCHA_TESTING', true );

$GLOBALS['wp_mock_options']    = array();
$GLOBALS['wp_mock_transients'] = array();
$GLOBALS['wp_mock_http_log']   = array();
$GLOBALS['wp_mock_http_fn']    = null;
$GLOBALS['wp_mock_actions']    = array();

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function is_admin() { return true; }
function is_network_admin() { return false; }
function is_multisite() { return false; }
function get_current_user_id() { return 1; }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['wp_mock_options'] ) ? $GLOBALS['wp_mock_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['wp_mock_options'][ $name ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wp_mock_transients'][ $key ] ); return true; }
function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['wp_mock_transients'][ $key ] = array(
		'value'   => $value,
		'expires' => $expiration > 0 ? time() + (int) $expiration : 0,
	);
	return true;
}
function get_transient( $key ) {
	if ( ! array_key_exists( $key, $GLOBALS['wp_mock_transients'] ) ) {
		return false;
	}
	$entry = $GLOBALS['wp_mock_transients'][ $key ];
	if ( $entry['expires'] > 0 && $entry['expires'] < time() ) {
		unset( $GLOBALS['wp_mock_transients'][ $key ] );
		return false;
	}
	return $entry['value'];
}
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' ); }
function __( $t, $domain = 'default' ) { unset( $domain ); return (string) $t; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_salt( $scheme = 'auth' ) { return 'audit-20270102-salt-' . $scheme; }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . md5( (string) $action ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return hash_equals( wp_create_nonce( $action ), (string) $nonce ) ? 1 : false; }
function do_action( $tag ) { $GLOBALS['wp_mock_actions'][] = $tag; }
function apply_filters( $tag, $value ) { return $value; }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }
function wp_remote_head( $url, $args = array() ) {
	$GLOBALS['wp_mock_http_log'][] = array( 'method' => 'HEAD', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['wp_mock_http_fn'] ) ) {
		return call_user_func( $GLOBALS['wp_mock_http_fn'], 'HEAD', $url, $args );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '' );
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wp_mock_http_log'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['wp_mock_http_fn'] ) ) {
		return call_user_func( $GLOBALS['wp_mock_http_fn'], 'GET', $url, $args );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => 'ok' );
}
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['wp_mock_http_log'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['wp_mock_http_fn'] ) ) {
		return call_user_func( $GLOBALS['wp_mock_http_fn'], 'POST', $url, $args );
	}
	return new WP_Error( 'http_request_failed', 'No mock HTTP handler.' );
}

require_once dirname( __DIR__ ) . '/wpcaptcha.php';

$plugin = WPCaptcha_Plugin::instance();
$passed = 0;
$failed = 0;

$assert = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		echo "[FAIL] {$label}\n";
	}
};

$reset = static function () {
	$GLOBALS['wp_mock_options']    = array();
	$GLOBALS['wp_mock_transients'] = array();
	$GLOBALS['wp_mock_http_log']   = array();
	$GLOBALS['wp_mock_http_fn']    = null;
	$GLOBALS['wp_mock_actions']    = array();
	$_POST                         = array();
};

$t0    = 1790000000.0;
$nonce = wp_create_nonce( WPCaptcha_FailOpen_L1::NONCE_ACTION );

// -----------------------------------------------------------------------------
// 1. [P0-WPC-A] Unconfigured WordYeah fallback -> render_widget emits 'none',
//    login fallback_used=1 degrades to Fail-Open L1 instead of locking out.
// -----------------------------------------------------------------------------
$reset();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'fallback_engine'      => 'wordyeah',
	'turnstile_site_key'   => 'ts_pk_audit_01',
	'turnstile_secret_key' => 'ts_sk_audit_01',
	'wordyeah_site_key'    => '',
	'wordyeah_secret_key'  => '',
	'fail_open_l1'         => true,
) );

$html = wpcaptcha_render_widget( array( 'scene' => 'wp_login' ) );
$assert( false !== strpos( $html, 'data-fallback-engine="none"' ), 'P0-A.1 render_widget outputs data-fallback-engine="none" when WordYeah is unconfigured' );
$assert( false === strpos( $html, 'data-fallback-engine="wordyeah"' ), 'P0-A.2 render_widget never emits data-fallback-engine="wordyeah" without WordYeah keys' );

$login_fb_res = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 4.0,
	'payload' => array(
		'wpcaptcha_fallback_used'              => '1',
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( true === $login_fb_res, 'P0-A.3 Login fallback_used=1 with unconfigured WordYeah passes human via Fail-Open L1' );

$login_fb_bot = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 4.0,
	'payload' => array(
		'wpcaptcha_fallback_used'              => '1',
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => 'bot_fill',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( is_wp_error( $login_fb_bot ) && 'wpcaptcha_l1_honeypot' === $login_fb_bot->get_error_code(), 'P0-A.4 Login fallback_used=1 still blocks honeypot bots via Fail-Open L1' );

// -----------------------------------------------------------------------------
// 2. [P0-WPC-B] Login empty token -> 2s cached upstream health probe ->
//    timeout/5xx records circuit failure & enters Fail-Open L1; healthy upstream returns missing_token.
// -----------------------------------------------------------------------------
$reset();
$plugin->options->update( array(
	'primary_engine'            => 'wordyeah',
	'wordyeah_site_key'         => 'wy_pk_audit_02',
	'wordyeah_secret_key'       => 'wy_sk_audit_02',
	'fail_open_l1'              => true,
	'circuit_breaker_threshold' => 2,
) );

// 2a. Upstream unreachable/500 on both WordYeah nodes -> Fail-Open L1 passes human & opens circuit after threshold.
$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 502 ), 'body' => 'Bad Gateway' );
};
$empty_outage_1 = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 3.0,
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( true === $empty_outage_1, 'P0-B.1 Login empty token passes via Fail-Open L1 when upstream probe returns 502' );
$assert( 2 === count( $GLOBALS['wp_mock_http_log'] ) && 'HEAD' === $GLOBALS['wp_mock_http_log'][0]['method'], 'P0-B.2 Probe used HEAD across configured WordYeah health endpoints' );
$assert( 2 === $GLOBALS['wp_mock_http_log'][0]['args']['timeout'], 'P0-B.3 Health probe enforces 2s timeout' );

// 2b. Second request reuses cached probe (0 additional HTTP calls) and opens circuit at threshold=2.
$empty_outage_2 = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 5.0,
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( true === $empty_outage_2, 'P0-B.4 Second login empty token passes via cached probe + Fail-Open L1' );
$assert( 2 === count( $GLOBALS['wp_mock_http_log'] ), 'P0-B.5 Health probe result cached in transient (0 extra HTTP calls)' );
$assert( true === $plugin->engine_manager->is_circuit_open( 'wordyeah' ), 'P0-B.6 Circuit breaker opened after repeated unhealthy probes' );

// 2c. Healthy upstream -> empty token on login still rejected with missing_token.
$reset();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'turnstile_site_key'   => 'ts_pk_audit_02c',
	'turnstile_secret_key' => 'ts_sk_audit_02c',
	'fail_open_l1'         => true,
) );
$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => '' );
};
$empty_healthy = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 3.0,
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( is_wp_error( $empty_healthy ) && 'wpcaptcha_missing_token' === $empty_healthy->get_error_code(), 'P0-B.7 Healthy upstream rejects empty login token with wpcaptcha_missing_token' );

// -----------------------------------------------------------------------------
// 3. [P1-WPC-1] Misconfigured secret key triggers alert + login Fail-Open L1 degradation.
// -----------------------------------------------------------------------------
$reset();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'turnstile_site_key'   => 'ts_pk_audit_03',
	'turnstile_secret_key' => 'ts_sk_WRONG_SECRET',
	'fail_open_l1'         => true,
) );
$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => false, 'error-codes' => array( 'invalid-input-secret' ) ) ),
	);
};
$bad_secret_login = wpcaptcha_verify_token( 'valid_ts_tok', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 4.0,
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( true === $bad_secret_login, 'P1-1.1 Misconfigured Turnstile secret degrades to Fail-Open L1 on wp_login instead of locking out admin' );
$assert( is_array( get_transient( WPCaptcha_Engine_Manager::CONFIG_ERROR_TRANSIENT ) ), 'P1-1.2 Config error alert transient recorded for admin notice' );

// Non-login context still rejects misconfigured secret with wpcaptcha_invalid_secret.
$bad_secret_comment = wpcaptcha_verify_token( 'valid_ts_tok', array( 'scene' => 'wp_comments' ) );
$assert( is_wp_error( $bad_secret_comment ) && 'wpcaptcha_invalid_secret' === $bad_secret_comment->get_error_code(), 'P1-1.3 Non-login form rejects invalid-input-secret with wpcaptcha_invalid_secret' );

// WordYeah HTTP 401 on normal token verification also degrades to Fail-Open L1 on login.
$reset();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_audit_03b',
	'wordyeah_secret_key' => 'wy_sk_WRONG',
	'fail_open_l1'        => true,
) );
$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 401 ),
		'body'     => json_encode( array( 'success' => false, 'error' => 'invalid_secret' ) ),
	);
};
$wy_401_login = wpcaptcha_verify_token( 'wy_tok_test', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 4.0,
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( true === $wy_401_login, 'P1-1.4 Misconfigured WordYeah HTTP 401 degrades to Fail-Open L1 on wp_login' );

// Admin save rejects public key pasted into secret field and clears config alert.
$save_bad_secret = $plugin->admin->handle_post_actions( array(
	'wpcaptcha_action'    => 'wpcaptcha_save_engines',
	'_wpnonce'            => wp_create_nonce( 'wpcaptcha_save_engines' ),
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_audit_03b',
	'wordyeah_secret_key' => 'wy_pk_pasted_wrong_slot',
) );
$assert( 'warn' === $save_bad_secret['level'] && 'wy_sk_WRONG' === $plugin->options->get( 'wordyeah_secret_key' ), 'P1-1.5 Admin save blocks public key pasted into wordyeah_secret_key' );
$assert( false === get_transient( WPCaptcha_Engine_Manager::CONFIG_ERROR_TRANSIENT ), 'P1-1.6 Saving engine settings clears stale config error alert transient' );

// -----------------------------------------------------------------------------
// 4. [P1-WPC-2] Fail-Open L1: no >24h nonce skip, single-use anti-replay jti.
// -----------------------------------------------------------------------------
$reset();
$ts_tok = $plugin->failopen_l1->generate_timestamp_token( $t0 );

$old_no_nonce = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $ts_tok,
	),
	$t0 + 86400.0 * 365.0
);
$assert( is_wp_error( $old_no_nonce ) && 'wpcaptcha_l1_expired' === $old_no_nonce->get_error_code(), 'P1-2.1 >24h token without nonce (1 year later) is rejected as expired' );

$l1_payload = array(
	WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
	WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $ts_tok,
	WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
);
$first_use  = $plugin->failopen_l1->verify( $l1_payload, $t0 + 5.0 );
$second_use = $plugin->failopen_l1->verify( $l1_payload, $t0 + 6.0 );
$assert( true === $first_use, 'P1-2.2 Fresh valid L1 token passes once' );
$assert( is_wp_error( $second_use ) && 'wpcaptcha_l1_replayed' === $second_use->get_error_code(), 'P1-2.3 Second submission replaying the same L1 token is rejected with wpcaptcha_l1_replayed' );

// -----------------------------------------------------------------------------
// 5. [P1-WPC-3] Turnstile-only site ignores spoofed X-WordYeah-Agent-Pass & RFC 9421 headers.
// -----------------------------------------------------------------------------
$reset();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'fallback_engine'      => 'none',
	'turnstile_site_key'   => 'ts_pk_audit_05',
	'turnstile_secret_key' => 'ts_sk_audit_05',
	'wordyeah_site_key'    => '',
	'wordyeah_secret_key'  => '',
	'fail_open_l1'         => true,
) );
$GLOBALS['wp_mock_http_fn'] = function ( $method, $url ) {
	if ( false !== strpos( $url, 'cloudflare.com' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '' );
	}
	return array( 'response' => array( 'code' => 502 ), 'body' => 'unreachable' );
};

$spoof_res = wpcaptcha_verify_token( '', array(
	'scene'   => 'wp_login',
	'now'     => $t0 + 4.0,
	'headers' => array(
		'X-WordYeah-Agent-Pass' => 'wy_ap_v1.attacker_spoof',
	),
	'payload' => array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $plugin->failopen_l1->generate_timestamp_token( $t0 ),
		WPCaptcha_FailOpen_L1::NONCE_FIELD     => $nonce,
	),
) );
$assert( is_wp_error( $spoof_res ) && 'wpcaptcha_missing_token' === $spoof_res->get_error_code(), 'P1-3.1 Spoofed X-WordYeah-Agent-Pass cannot bypass Turnstile-only site via Fail-Open L1' );

$hit_wy = false;
foreach ( $GLOBALS['wp_mock_http_log'] as $call ) {
	if ( false !== strpos( $call['url'], 'captcha.wenpai.net' ) || false !== strpos( $call['url'], 'captcha.wuyan.org' ) ) {
		$hit_wy = true;
	}
}
$assert( ! $hit_wy, 'P1-3.2 Zero outbound HTTP requests made to WordYeah endpoints on Turnstile-only site' );

$GLOBALS['wp_mock_http_log'] = array();
$spoof_verify = $plugin->engine_manager->verify( '', array(
	'headers' => array(
		'Signature-Input' => 'sig1=("@authority");created=1790000000',
		'Signature'       => 'sig1=:ZmFrZQ==:',
	),
) );
$assert( 'turnstile' === $spoof_verify['engine'] && 'missing_token' === $spoof_verify['error_code'], 'P1-3.3 verify() keeps Turnstile engine when WordYeah is unconfigured despite RFC 9421 headers' );
$assert( 0 === count( $GLOBALS['wp_mock_http_log'] ), 'P1-3.4 Zero outbound HTTP requests from verify() on spoofed RFC 9421 headers' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
