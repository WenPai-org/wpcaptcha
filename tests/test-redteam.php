<?php
/**
 * Standalone PHP 7.4+ red-team security test suite for WPCaptcha.
 *
 * Run: php tests/test-redteam.php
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
$GLOBALS['wp_mock_abilities']  = array();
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
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['wp_mock_options'] ) ? $GLOBALS['wp_mock_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['wp_mock_options'][ $name ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wp_mock_transients'][ $key ] ); return true; }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $header ) {
	if ( ! is_array( $r ) || empty( $r['headers'] ) || ! is_array( $r['headers'] ) ) {
		return '';
	}
	$target = strtolower( (string) $header );
	foreach ( $r['headers'] as $k => $v ) {
		if ( strtolower( (string) $k ) === $target ) {
			return (string) $v;
		}
	}
	return '';
}
function wp_salt( $scheme = 'auth' ) { return 'redteam-salt-' . $scheme . '-s3cr3t999'; }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . md5( (string) $action ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return hash_equals( wp_create_nonce( $action ), (string) $nonce ) ? 1 : false; }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function wp_register_ability( $name, $config ) { $GLOBALS['wp_mock_abilities'][ $name ] = $config; }
function do_action( $tag ) { $GLOBALS['wp_mock_actions'][] = $tag; }
function apply_filters( $tag, $value ) { return $value; }
function is_admin() { return false; }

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

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['wp_mock_transients'][ $key ] = array(
		'value'   => $value,
		'expires' => $expiration > 0 ? time() + (int) $expiration : 0,
	);
	return true;
}

function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['wp_mock_http_log'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['wp_mock_http_fn'] ) ) {
		return call_user_func( $GLOBALS['wp_mock_http_fn'], 'POST', $url, $args );
	}
	return new WP_Error( 'http_request_failed', 'No mock HTTP handler configured.' );
}

function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wp_mock_http_log'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['wp_mock_http_fn'] ) ) {
		return call_user_func( $GLOBALS['wp_mock_http_fn'], 'GET', $url, $args );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => 'ok' );
}

require_once dirname( __DIR__ ) . '/wpcaptcha.php';

$passed = 0;
$failed = 0;

function reset_redteam_mocks() {
	$GLOBALS['wp_mock_options']    = array();
	$GLOBALS['wp_mock_transients'] = array();
	$GLOBALS['wp_mock_http_log']   = array();
	$GLOBALS['wp_mock_http_fn']    = null;
	$GLOBALS['wp_mock_abilities']  = array();
	$GLOBALS['wp_mock_actions']    = array();
	$_POST                         = array();
}

function rt_assert_true( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
		echo "[PASS] {$label}\n";
	} else {
		$failed++;
		echo "[FAIL] {$label}\n";
	}
}

function rt_assert_same( $expected, $actual, $label ) {
	rt_assert_true( $expected === $actual, $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$plugin = WPCaptcha_Plugin::instance();

// Vector 1: Oversized 64 KB token payload rejected immediately with WP_Error (0 upstream HTTP calls).
reset_redteam_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_rt_1',
	'wordyeah_secret_key' => 'wy_secret_rt_1_do_not_leak',
) );
$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => true ) ) );
};

$oversized_64k = str_repeat( 'A', 65536 );
$res_64k       = wpcaptcha_verify_token( $oversized_64k );
rt_assert_true( is_wp_error( $res_64k ), 'R1.1 Oversized 64 KB token rejected with WP_Error' );
rt_assert_same( 'wpcaptcha_token_too_large', $res_64k->get_error_code(), 'R1.2 Error code is wpcaptcha_token_too_large' );
rt_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'R1.3 Zero upstream HTTP calls made for 64 KB payload' );

$boundary_over = str_repeat( 'B', WPCaptcha_Engine_WordYeah::MAX_TOKEN_BYTES + 1 );
$res_over      = wpcaptcha_verify_token( $boundary_over );
rt_assert_true( is_wp_error( $res_over ) && 'wpcaptcha_token_too_large' === $res_over->get_error_code(), 'R1.4 16385-byte boundary token rejected' );
rt_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'R1.5 Zero upstream HTTP calls made for 16385-byte payload' );

$boundary_exact = str_repeat( 'C', WPCaptcha_Engine_WordYeah::MAX_TOKEN_BYTES );
$res_exact      = wpcaptcha_verify_token( $boundary_exact );
rt_assert_same( true, $res_exact, 'R1.6 Exact 16384-byte token allowed through to upstream' );
rt_assert_same( 1, count( $GLOBALS['wp_mock_http_log'] ), 'R1.7 Upstream called once for exact 16384-byte token' );

// Vector 2: Tampered wpcaptcha_ts timestamp signature rejected by WPCaptcha_FailOpen_L1.
reset_redteam_mocks();
$t0        = 1750000000.0;
$valid_ts  = $plugin->failopen_l1->generate_timestamp_token( $t0 );
$parts     = explode( '.', $valid_ts );
$sig_idx   = count( $parts ) - 1;
$bad_char  = ( 'a' === $parts[ $sig_idx ][0] ) ? 'b' : 'a';
$t_parts   = $parts;
$t_parts[ $sig_idx ] = $bad_char . substr( $parts[ $sig_idx ], 1 );
$tampered  = implode( '.', $t_parts );
$res_sig   = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $tampered,
	),
	$t0 + 5.0
);
rt_assert_true( is_wp_error( $res_sig ), 'R2.1 Tampered signature returns WP_Error' );
rt_assert_same( 'wpcaptcha_l1_invalid_signature', $res_sig->get_error_code(), 'R2.2 Tampered signature code is wpcaptcha_l1_invalid_signature' );

$f_parts    = $parts;
$f_parts[0] = (string) ( (int) $parts[0] - 10 );
$forged_ts  = implode( '.', $f_parts );
$res_forge  = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $forged_ts,
	),
	$t0 + 5.0
);
rt_assert_true( is_wp_error( $res_forge ) && 'wpcaptcha_l1_invalid_signature' === $res_forge->get_error_code(), 'R2.3 Altered timestamp with original signature rejected' );

$res_malformed = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => '1e10.000.' . $parts[ $sig_idx ],
	),
	$t0 + 5.0
);
rt_assert_true( is_wp_error( $res_malformed ) && 'wpcaptcha_l1_invalid_timestamp' === $res_malformed->get_error_code(), 'R2.4 Non-digit timestamp rejected as malformed' );

$res_arr_ts = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => array( $valid_ts ),
	),
	$t0 + 5.0
);
rt_assert_true( is_wp_error( $res_arr_ts ) && 'wpcaptcha_l1_invalid_timestamp' === $res_arr_ts->get_error_code(), 'R2.5 Array-typed timestamp rejected safely without notice' );

// Vector 3: Future-dated wpcaptcha_ts (clock tampering) rejected.
$future_ts  = $plugin->failopen_l1->generate_timestamp_token( $t0 + 60.0 );
$res_future = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $future_ts,
	),
	$t0
);
rt_assert_true( is_wp_error( $res_future ), 'R3.1 Future-dated (+60s) wpcaptcha_ts rejected with WP_Error' );
rt_assert_same( 'wpcaptcha_l1_future_timestamp', $res_future->get_error_code(), 'R3.2 Future-dated code is wpcaptcha_l1_future_timestamp' );

$slight_future = $plugin->failopen_l1->generate_timestamp_token( $t0 + 0.5 );
$res_slight    = $plugin->failopen_l1->verify(
	array(
		WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
		WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $slight_future,
	),
	$t0
);
rt_assert_true( is_wp_error( $res_slight ) && 'wpcaptcha_l1_future_timestamp' === $res_slight->get_error_code(), 'R3.3 Slightly future-dated (+0.5s) wpcaptcha_ts rejected' );

// Vector 4: Honeypot field filled by bot rejected even when upstream circuit is open.
reset_redteam_mocks();
$plugin->options->update( array(
	'primary_engine'            => 'wordyeah',
	'wordyeah_site_key'         => 'wy_site_cb_rt',
	'wordyeah_secret_key'       => 'wy_secret_cb_rt_999',
	'wordyeah_verify_endpoint'  => 'https://captcha.wenpai.net/v1/siteverify',
	'wordyeah_fallback_verify_endpoint' => '',
	'circuit_breaker_threshold' => 3,
	'fail_open_l1'              => true,
) );
$GLOBALS['wp_mock_http_fn'] = function () {
	return new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );
};

$valid_nonce = wp_create_nonce( WPCaptcha_FailOpen_L1::NONCE_ACTION );
$human_post  = array(
	'wordyeah_token'                       => 'wy_tok_cb',
	WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
	WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $valid_ts,
	WPCaptcha_FailOpen_L1::NONCE_FIELD     => $valid_nonce,
);
for ( $i = 0; $i < 3; $i++ ) {
	$iter_post = $human_post;
	$iter_post[ WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD ] = $plugin->failopen_l1->generate_timestamp_token( $t0 );
	wpcaptcha_verify_token( 'wy_tok_cb_' . $i, array( 'payload' => $iter_post, 'now' => $t0 + 3.0 ) );
}
rt_assert_same( true, $plugin->engine_manager->is_circuit_open( 'wordyeah' ), 'R4.1 WordYeah circuit breaker opened after 3 failures' );
$http_calls_before = count( $GLOBALS['wp_mock_http_log'] );

$bot_post                                          = $human_post;
$bot_post[ WPCaptcha_FailOpen_L1::HONEYPOT_FIELD ] = 'http://bot-spam.invalid';
$res_bot_open                                      = wpcaptcha_verify_token( 'wy_tok_bot', array( 'payload' => $bot_post, 'now' => $t0 + 5.0 ) );
rt_assert_true( is_wp_error( $res_bot_open ), 'R4.2 Bot with filled honeypot rejected while circuit is open' );
rt_assert_same( 'wpcaptcha_l1_honeypot', $res_bot_open->get_error_code(), 'R4.3 Open-circuit bot rejected with wpcaptcha_l1_honeypot' );
rt_assert_same( $http_calls_before, count( $GLOBALS['wp_mock_http_log'] ), 'R4.4 Zero additional upstream HTTP calls while circuit open' );

$bot_array_post                                          = $human_post;
$bot_array_post[ WPCaptcha_FailOpen_L1::HONEYPOT_FIELD ] = array( 'bot' );
$res_bot_arr                                             = wpcaptcha_verify_token( 'wy_tok_bot_arr', array( 'payload' => $bot_array_post, 'now' => $t0 + 5.0 ) );
rt_assert_true( is_wp_error( $res_bot_arr ) && 'wpcaptcha_l1_honeypot' === $res_bot_arr->get_error_code(), 'R4.5 Array-typed honeypot rejected safely while circuit open' );

// Vector 5: wordyeah-pow-v2 base64 JSON payload verified cleanly through WPCaptcha_Engine_WordYeah.
reset_redteam_mocks();
$wy_secret = 'wy_pow_v2_secret_key_abcdef123456';
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_pow_v2',
	'wordyeah_secret_key' => $wy_secret,
) );

$pow_v2_payload = array(
	'version'   => 'wordyeah-pow-v2',
	'challenge' => 'ch_20261204_8f4a2c1e9b0d',
	'nonce'     => 48291,
	'hash'      => hash( 'sha256', 'ch_20261204_8f4a2c1e9b0d:48291' ),
	'ts'        => 1796396100,
);
$pow_v2_token   = base64_encode( json_encode( $pow_v2_payload ) );
$captured_body  = '';
$captured_sig   = '';

$GLOBALS['wp_mock_http_fn'] = function ( $method, $url, $args ) use ( &$captured_body, &$captured_sig, $wy_secret ) {
	$captured_body = isset( $args['body'] ) ? (string) $args['body'] : '';
	$captured_sig  = isset( $args['headers']['X-WordYeah-Signature'] ) ? (string) $args['headers']['X-WordYeah-Signature'] : '';
	$resp_body     = json_encode( array( 'success' => true, 'version' => 'wordyeah-pow-v2' ) );
	return array(
		'response' => array( 'code' => 200 ),
		'headers'  => array( 'X-WordYeah-Signature' => hash_hmac( 'sha256', $resp_body, $wy_secret ) ),
		'body'     => $resp_body,
	);
};

$res_pow = wpcaptcha_verify_token( $pow_v2_token, array( 'action' => "comment\r\nX-Injected: evil" ) );
rt_assert_same( true, $res_pow, 'R5.1 wordyeah-pow-v2 base64 JSON token verified cleanly' );
$sent_json = json_decode( $captured_body, true );
rt_assert_same( $pow_v2_token, isset( $sent_json['token'] ) ? $sent_json['token'] : '', 'R5.2 Exact wordyeah-pow-v2 base64 payload forwarded intact' );
rt_assert_true( false === strpos( isset( $sent_json['action'] ) ? $sent_json['action'] : '', "\r" ) && false === strpos( isset( $sent_json['action'] ) ? $sent_json['action'] : '', "\n" ), 'R5.3 CRLF control chars stripped from action field' );

$wy_engine = $plugin->engine_manager->get_engine( 'wordyeah' );
rt_assert_same( true, $wy_engine->verify_signature( $captured_body, $captured_sig, $wy_secret ), 'R5.4 Request HMAC signature validates via constant-time verify_signature()' );
rt_assert_same( false, $wy_engine->verify_signature( $captured_body, str_repeat( '0', 64 ), $wy_secret ), 'R5.5 Forged HMAC signature rejected by verify_signature()' );

// Forged upstream response signature rejected.
$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'headers'  => array( 'X-WordYeah-Signature' => str_repeat( 'f', 64 ) ),
		'body'     => json_encode( array( 'success' => true ) ),
	);
};
$res_bad_resp_sig = wpcaptcha_verify_token( $pow_v2_token );
rt_assert_true( is_wp_error( $res_bad_resp_sig ) && 'wpcaptcha_invalid_response_signature' === $res_bad_resp_sig->get_error_code(), 'R5.6 Forged upstream X-WordYeah-Signature rejected' );

// Header sanitization strict UTF-8 & control-char stripping.
$dirty_hdr = "ok\r\nX-Evil: 1\n\0\x1F\x7F\xFF\xFEend";
$clean_hdr = WPCaptcha_Engine_WordYeah::sanitize_header_value( $dirty_hdr );
rt_assert_true( false === strpos( $clean_hdr, "\r" ) && false === strpos( $clean_hdr, "\n" ) && false === strpos( $clean_hdr, "\0" ), 'R5.7 Control chars stripped from header value' );
rt_assert_same( 1, preg_match( '//u', $clean_hdr ), 'R5.8 Sanitized header value is strictly valid UTF-8' );

// Vector 6: Zero raw secrets in WP_Error error messages or debug data.
reset_redteam_mocks();
$raw_secret = 'wy_ultra_secret_key_9876543210_xyz';
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_secret_test',
	'wordyeah_secret_key' => $raw_secret,
	'fail_open_l1'        => false,
) );

// 6a: Upstream JSON error echoes raw secret.
$GLOBALS['wp_mock_http_fn'] = function () use ( $raw_secret ) {
	return array(
		'response' => array( 'code' => 400 ),
		'body'     => json_encode( array( 'success' => false, 'error' => 'Auth failed for secret ' . $raw_secret ) ),
	);
};
$err_upstream = wpcaptcha_verify_token( 'some_token_secret_test' );
rt_assert_true( is_wp_error( $err_upstream ), 'R6.1 Upstream error returns WP_Error' );
rt_assert_true( false === strpos( $err_upstream->get_error_message(), $raw_secret ), 'R6.2 Raw secret scrubbed from WP_Error message on upstream error' );
rt_assert_true( false === strpos( json_encode( $err_upstream->get_error_data() ), $raw_secret ), 'R6.3 Raw secret absent from WP_Error data on upstream error' );

// 6b: Transport WP_Error echoes raw secret.
$GLOBALS['wp_mock_http_fn'] = function () use ( $raw_secret ) {
	return new WP_Error( 'http_request_failed', 'Connection failed with key ' . $raw_secret );
};
$err_transport = wpcaptcha_verify_token( 'some_token_transport_test' );
rt_assert_true( is_wp_error( $err_transport ), 'R6.4 Transport failure returns WP_Error when fail_open_l1=false' );
rt_assert_true( false === strpos( $err_transport->get_error_message(), $raw_secret ), 'R6.5 Raw secret scrubbed from WP_Error message on transport error' );
rt_assert_true( false === strpos( json_encode( $err_transport->get_error_data() ), $raw_secret ), 'R6.6 Raw secret absent from WP_Error data on transport error' );

// 6c: FailOpen L1 WP_Error never exposes signing salt/secret.
$l1_salt = wp_salt( 'nonce' );
$l1_err  = $plugin->failopen_l1->verify(
	array( WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $tampered ),
	$t0 + 5.0
);
rt_assert_true( is_wp_error( $l1_err ), 'R6.7 FailOpen L1 returns WP_Error on invalid signature' );
rt_assert_true( false === strpos( $l1_err->get_error_message(), $l1_salt ), 'R6.8 L1 signing key absent from WP_Error message' );
rt_assert_true( false === strpos( json_encode( $l1_err->get_error_data() ), $l1_salt ), 'R6.9 L1 signing key absent from WP_Error data' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
