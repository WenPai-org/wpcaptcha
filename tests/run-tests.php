<?php
/**
 * Standalone zero-dependency PHP 7.4+ unit test suite for WPCaptcha core.
 *
 * Run: php tests/run-tests.php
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
function wp_salt( $scheme = 'auth' ) { return 'test-salt-' . $scheme; }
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

function reset_mocks() {
	$GLOBALS['wp_mock_options']    = array();
	$GLOBALS['wp_mock_transients'] = array();
	$GLOBALS['wp_mock_http_log']   = array();
	$GLOBALS['wp_mock_http_fn']    = null;
	$GLOBALS['wp_mock_abilities']  = array();
	$GLOBALS['wp_mock_actions']    = array();
	$_POST                         = array();
}

function assert_true( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
		echo "[PASS] {$label}\n";
	} else {
		$failed++;
		echo "[FAIL] {$label}\n";
	}
}

function assert_same( $expected, $actual, $label ) {
	assert_true( $expected === $actual, $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

// Test 1: WordYeah native verify pass, fail, and wuyan.org failover.
reset_mocks();
$plugin = WPCaptcha_Plugin::instance();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_site_123',
	'wordyeah_secret_key' => 'wy_super_secret_token_999',
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => true ) ) );
};

$res = wpcaptcha_verify_token( 'valid_wy_token_abc' );
assert_same( true, $res, 'T1.1 WordYeah native verify passes' );
assert_same( 'https://captcha.wenpai.net/v1/siteverify', $GLOBALS['wp_mock_http_log'][0]['url'], 'T1.2 WordYeah uses primary verify endpoint' );
assert_same( 3, $GLOBALS['wp_mock_http_log'][0]['args']['timeout'], 'T1.3 WordYeah enforces strict 3s timeout' );
assert_true( ! empty( $GLOBALS['wp_mock_http_log'][0]['args']['headers']['X-WordYeah-Signature'] ), 'T1.4 WordYeah sends HMAC signature header' );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => false, 'error' => 'invalid_token' ) ) );
};
$res_fail = wpcaptcha_verify_token( 'bad_wy_token' );
assert_true( is_wp_error( $res_fail ), 'T1.5 WordYeah invalid token returns WP_Error' );

$GLOBALS['wp_mock_http_log'] = array();
$GLOBALS['wp_mock_http_fn']  = function ( $method, $url ) {
	if ( false !== strpos( $url, 'captcha.wenpai.net' ) ) {
		return array( 'response' => array( 'code' => 502 ), 'body' => 'bad gateway' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'verified' => true ) ) );
};
$res_failover = wpcaptcha_verify_token( 'wy_failover_token' );
assert_same( true, $res_failover, 'T1.6 WordYeah fails over to captcha.wuyan.org on primary 5xx' );
assert_same( 2, count( $GLOBALS['wp_mock_http_log'] ), 'T1.7 WordYeah attempted primary then fallback endpoint' );
assert_same( 'https://captcha.wuyan.org/v1/siteverify', $GLOBALS['wp_mock_http_log'][1]['url'], 'T1.8 Second attempt hit captcha.wuyan.org' );

// Test 2: Turnstile primary -> client fallback flag -> WordYeah verify pass.
reset_mocks();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'fallback_engine'      => 'wordyeah',
	'turnstile_site_key'   => 'ts_site_001',
	'turnstile_secret_key' => 'ts_secret_top_001',
	'wordyeah_secret_key'  => 'wy_secret_fallback_002',
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => true ) ) );
};

$fallback_res = wpcaptcha_verify_token( '', array(
	'payload' => array(
		'wpcaptcha_fallback_used' => '1',
		'wordyeah_token'          => 'wy_fallback_solved_token',
	),
) );
assert_same( true, $fallback_res, 'T2.1 Turnstile primary routes fallback_used=1 to WordYeah and passes' );
assert_same( 'https://captcha.wenpai.net/v1/siteverify', $GLOBALS['wp_mock_http_log'][0]['url'], 'T2.2 Fallback verification called WordYeah instead of Turnstile' );
$stats = $plugin->engine_manager->get_daily_stats();
assert_same( 1, $stats['fallback_triggered'], 'T2.3 Daily fallback_triggered counter incremented' );

// Test 3: reCAPTCHA.net URL assertion (NEVER google.com when CN mirror enabled).
reset_mocks();
$plugin->options->update( array(
	'primary_engine'          => 'recaptcha',
	'recaptcha_site_key'      => 'rc_site_cn_1',
	'recaptcha_secret_key'    => 'rc_secret_cn_999',
	'recaptcha_use_cn_mirror' => true,
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => true, 'score' => 0.9 ) ) );
};

$rc_widget = wpcaptcha_render_widget();
assert_true( false !== strpos( $rc_widget, 'https://www.recaptcha.net/recaptcha/api.js' ), 'T3.1 reCAPTCHA widget uses recaptcha.net api.js' );
assert_true( false === strpos( $rc_widget, 'google.com' ), 'T3.2 reCAPTCHA widget never references google.com when CN mirror enabled' );

$rc_res = wpcaptcha_verify_token( 'rc_token_xyz' );
assert_same( true, $rc_res, 'T3.3 reCAPTCHA verify passes' );
assert_same( 'https://www.recaptcha.net/recaptcha/api/siteverify', $GLOBALS['wp_mock_http_log'][0]['url'], 'T3.4 reCAPTCHA verify strictly calls recaptcha.net' );
assert_true( false === strpos( $GLOBALS['wp_mock_http_log'][0]['url'], 'google.com' ), 'T3.5 reCAPTCHA verify URL never hits google.com' );

// Test 4: 3s timeout -> circuit opens after 3 failures -> Fail-Open L1 human pass & bot block.
reset_mocks();
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'turnstile_site_key'   => 'ts_site_cb',
	'turnstile_secret_key' => 'ts_secret_cb_12345',
	'server_timeout_sec'   => 3,
	'fail_open_l1'         => true,
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 3001 milliseconds' );
};

$t0          = 1700000000.0;
$valid_ts    = $plugin->failopen_l1->generate_timestamp_token( $t0 );
$valid_nonce = wp_create_nonce( WPCaptcha_FailOpen_L1::NONCE_ACTION );
$human_post  = array(
	'cf-turnstile-response'                => 'ts_token_1',
	WPCaptcha_FailOpen_L1::HONEYPOT_FIELD  => '',
	WPCaptcha_FailOpen_L1::TIMESTAMP_FIELD => $valid_ts,
	WPCaptcha_FailOpen_L1::NONCE_FIELD     => $valid_nonce,
);

for ( $i = 1; $i <= 3; $i++ ) {
	$r = wpcaptcha_verify_token( 'ts_tok_' . $i, array( 'payload' => $human_post, 'now' => $t0 + 3.0 ) );
	assert_same( true, $r, "T4.{$i} Timeout #{$i} passes human via Fail-Open L1" );
}

assert_same( true, $plugin->engine_manager->is_circuit_open( 'turnstile' ), 'T4.4 Circuit breaker opens after 3 consecutive timeouts' );
assert_same( 3, count( $GLOBALS['wp_mock_http_log'] ), 'T4.5 Exactly 3 upstream HTTP calls made before circuit opened' );

$r4 = wpcaptcha_verify_token( 'ts_tok_4', array( 'payload' => $human_post, 'now' => $t0 + 4.0 ) );
assert_same( true, $r4, 'T4.6 4th human request passes via open-circuit Fail-Open L1' );
assert_same( 3, count( $GLOBALS['wp_mock_http_log'] ), 'T4.7 Open circuit short-circuited without calling wp_remote_post' );
assert_same( 4, $plugin->engine_manager->get_failopen_count(), 'T4.8 Audit counter wpcaptcha_failopen_count incremented to 4' );

$bot_post                                          = $human_post;
$bot_post[ WPCaptcha_FailOpen_L1::HONEYPOT_FIELD ] = 'spam-bot-value';
$r_bot = wpcaptcha_verify_token( 'ts_tok_bot', array( 'payload' => $bot_post, 'now' => $t0 + 5.0 ) );
assert_true( is_wp_error( $r_bot ) && 'wpcaptcha_l1_honeypot' === $r_bot->get_error_code(), 'T4.9 Honeypot bot blocked with WP_Error during Fail-Open L1' );

$r_fast = wpcaptcha_verify_token( 'ts_tok_fast', array( 'payload' => $human_post, 'now' => $t0 + 0.5 ) );
assert_true( is_wp_error( $r_fast ) && 'wpcaptcha_l1_too_fast' === $r_fast->get_error_code(), 'T4.10 Sub-1.2s submission blocked with WP_Error' );

$r_cached = wpcaptcha_verify_token( 'ts_tok_cached', array( 'payload' => $human_post, 'now' => $t0 + 90000.0 ) );
assert_same( true, $r_cached, 'T4.11 Page cached >24h degrades gracefully in Fail-Open L1' );

$plugin->options->update( array( 'fail_open_l1' => false ) );
$r_closed = wpcaptcha_verify_token( 'ts_tok_closed', array( 'payload' => $human_post, 'now' => $t0 + 6.0 ) );
assert_true( is_wp_error( $r_closed ) && 'wpcaptcha_upstream_unavailable' === $r_closed->get_error_code(), 'T4.12 Fail-Closed mode returns WP_Error on open circuit' );

// Test 5: Interop API contract & WP 7.0 Abilities.
assert_same( true, wpcaptcha_is_available(), 'T5.1 wpcaptcha_is_available returns true' );
assert_same( true, wpcaptcha_supports( 'wordyeah' ), 'T5.2 wpcaptcha_supports wordyeah' );
assert_same( true, wpcaptcha_supports( 'dual_fallback' ), 'T5.3 wpcaptcha_supports dual_fallback' );
assert_same( true, wpcaptcha_supports( 'failopen_l1' ), 'T5.4 wpcaptcha_supports failopen_l1' );
assert_same( false, wpcaptcha_supports( 'nonexistent_cap' ), 'T5.5 wpcaptcha_supports unknown capability returns false' );

$empty_err = wpcaptcha_verify_token( '', array( 'engine' => 'wordyeah' ) );
assert_true( is_wp_error( $empty_err ) && false !== $empty_err, 'T5.6 wpcaptcha_verify_token returns WP_Error (never raw false)' );

WPCaptcha_Abilities::register_abilities();
assert_true( isset( $GLOBALS['wp_mock_abilities']['wpcaptcha/get-status'] ), 'T5.7 Registers wpcaptcha/get-status ability' );
assert_true( isset( $GLOBALS['wp_mock_abilities']['wpcaptcha/verify-token'] ), 'T5.8 Registers wpcaptcha/verify-token ability' );

// Test 6: Secret masking in status/doctor/abilities & ecosystem helper.
$raw_wy_secret = 'wy_LIVE_SECRET_DO_NOT_LEAK_7788';
$raw_ts_secret = 'ts_LIVE_SECRET_DO_NOT_LEAK_9900';
$raw_rc_secret = 'rc_LIVE_SECRET_DO_NOT_LEAK_1122';

$plugin->options->update( array(
	'primary_engine'       => 'wordyeah',
	'wordyeah_secret_key'  => $raw_wy_secret,
	'turnstile_secret_key' => $raw_ts_secret,
	'recaptcha_secret_key' => $raw_rc_secret,
	'fail_open_l1'         => true,
) );
update_option( 'wenpai_site_binding', array( 'site_id' => 'wp-site-88', 'white_label' => true ) );
update_option( 'active_plugins', array( 'wordyeah-captcha/wordyeah-captcha.php' ) );

$status_json  = json_encode( WPCaptcha_CLI::build_status_report() );
$doctor_json  = json_encode( WPCaptcha_CLI::run_doctor( false ) );
$ability_json = json_encode( WPCaptcha_Abilities::execute_get_status() );

foreach ( array( $raw_wy_secret, $raw_ts_secret, $raw_rc_secret ) as $idx => $secret ) {
	$n = $idx + 1;
	assert_true( false === strpos( $status_json, $secret ), "T6.{$n}a Raw secret #{$n} masked in CLI status output" );
	assert_true( false === strpos( $doctor_json, $secret ), "T6.{$n}b Raw secret #{$n} absent in CLI doctor output" );
	assert_true( false === strpos( $ability_json, $secret ), "T6.{$n}c Raw secret #{$n} masked in Abilities status output" );
}

$eco = $plugin->ecosystem->get_status_summary();
assert_same( true, $eco['site_binding']['bound'], 'T6.4 Ecosystem reads shared wenpai_site_binding' );
assert_same( true, $eco['white_labeled'], 'T6.5 Ecosystem honors white_label flag' );
assert_same( true, $eco['sibling_plugin']['active'], 'T6.6 Ecosystem detects sibling wordyeah-captcha safely' );

WPCaptcha_CLI::reset_circuit_breakers( 'turnstile' );
assert_same( false, $plugin->engine_manager->is_circuit_open( 'turnstile' ), 'T6.7 CLI reset-circuit closes open circuit breaker' );

// Execute all companion standalone suites so `php tests/run-tests.php` verifies the entire repository.
$companion_suites = array(
	__DIR__ . '/test-admin.php',
	__DIR__ . '/test-integrations.php',
	__DIR__ . '/test-redteam.php',
	__DIR__ . '/test-release-pack.php',
	__DIR__ . '/test-agent-cli.php',
);

foreach ( $companion_suites as $suite_path ) {
	if ( ! is_file( $suite_path ) ) {
		$failed++;
		echo '[FAIL] Missing companion test suite: ' . basename( $suite_path ) . "\n";
		continue;
	}

	$suite_out  = array();
	$suite_code = 0;
	$php_bin    = defined( 'PHP_BINARY' ) && '' !== PHP_BINARY ? PHP_BINARY : 'php';
	exec( escapeshellarg( $php_bin ) . ' ' . escapeshellarg( $suite_path ) . ' 2>&1', $suite_out, $suite_code );

	$suite_summary_found = false;
	foreach ( $suite_out as $line ) {
		if ( preg_match( '/^Summary:\s*(\d+)\s+passed,\s*(\d+)\s+failed\./', $line, $m ) ) {
			$passed              += (int) $m[1];
			$failed              += (int) $m[2];
			$suite_summary_found  = true;
			continue;
		}
		if ( '' !== trim( $line ) ) {
			echo $line . "\n";
		}
	}

	if ( 0 !== $suite_code && ! $suite_summary_found ) {
		$failed++;
		echo '[FAIL] Companion suite exited non-zero: ' . basename( $suite_path ) . "\n";
	}
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
