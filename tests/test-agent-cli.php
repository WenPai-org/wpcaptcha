<?php
/**
 * Standalone PHP 7.4+ unit test suite for Round G Lane 3:
 * - AI Agent authentication passthrough (X-WordYeah-Agent-Pass & RFC 9421)
 * - WordYeah v0.6.0 response fields (principal_type, agent_id, auth_method, solve_anomaly)
 * - WordPress hooks (wpcaptcha_allow_verified_agent filter & wpcaptcha_agent_verified action)
 * - One-command WP-CLI setup (wp wpcaptcha setup / WPCaptcha_CLI::run_setup)
 * - WordPress Abilities API (wpcaptcha/configure-wordyeah)
 *
 * Run: php tests/test-agent-cli.php
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPCAPTCHA_TESTING' ) ) {
	define( 'WPCAPTCHA_TESTING', true );
}
if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

$GLOBALS['wp_mock_options']      = array();
$GLOBALS['wp_mock_transients']   = array();
$GLOBALS['wp_mock_http_log']     = array();
$GLOBALS['wp_mock_http_fn']      = null;
$GLOBALS['wp_mock_abilities']    = array();
$GLOBALS['wp_mock_actions']      = array();
$GLOBALS['wp_mock_action_calls'] = array();
$GLOBALS['wp_mock_action_hooks'] = array();
$GLOBALS['wp_mock_filters']      = array();
$GLOBALS['wp_mock_can_manage']   = true;
$GLOBALS['wp_cli_lines']         = array();
$GLOBALS['wp_cli_successes']     = array();
$GLOBALS['wp_cli_errors']        = array();
$GLOBALS['wp_cli_commands']      = array();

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

class WP_CLI {
	public static function add_command( $name, $callable ) {
		$GLOBALS['wp_cli_commands'][ $name ] = $callable;
	}
	public static function line( $msg = '' ) {
		$GLOBALS['wp_cli_lines'][] = (string) $msg;
	}
	public static function success( $msg ) {
		$GLOBALS['wp_cli_successes'][] = (string) $msg;
	}
	public static function error( $msg ) {
		$GLOBALS['wp_cli_errors'][] = (string) $msg;
	}
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['wp_mock_options'] ) ? $GLOBALS['wp_mock_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['wp_mock_options'][ $name ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wp_mock_transients'][ $key ] ); return true; }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }
function wp_salt( $scheme = 'auth' ) { return 'agent-test-salt-' . $scheme; }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . md5( (string) $action ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return hash_equals( wp_create_nonce( $action ), (string) $nonce ) ? 1 : false; }
function current_user_can( $cap ) { return 'manage_options' === $cap && ! empty( $GLOBALS['wp_mock_can_manage'] ); }
function wp_register_ability( $name, $config ) { $GLOBALS['wp_mock_abilities'][ $name ] = $config; }
function is_admin() { return false; }

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 4 ) {
	$GLOBALS['wp_mock_filters'][ $tag ][ (int) $priority ][] = array(
		'callback'      => $callback,
		'accepted_args' => (int) $accepted_args,
	);
	return true;
}

function apply_filters( $tag, $value ) {
	$args = func_get_args();
	array_shift( $args );
	if ( empty( $GLOBALS['wp_mock_filters'][ $tag ] ) || ! is_array( $GLOBALS['wp_mock_filters'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['wp_mock_filters'][ $tag ] );
	foreach ( $GLOBALS['wp_mock_filters'][ $tag ] as $hooks ) {
		foreach ( $hooks as $hook ) {
			$slice   = array_slice( $args, 0, max( 1, (int) $hook['accepted_args'] ) );
			$value   = call_user_func_array( $hook['callback'], $slice );
			$args[0] = $value;
		}
	}
	return $value;
}

function do_action( $tag ) {
	$args                            = func_get_args();
	$action_args                     = array_slice( $args, 1 );
	$GLOBALS['wp_mock_actions'][]    = $tag;
	$GLOBALS['wp_mock_action_calls'][] = array(
		'tag'  => $tag,
		'args' => $action_args,
	);
	if ( ! empty( $GLOBALS['wp_mock_action_hooks'][ $tag ] ) && is_array( $GLOBALS['wp_mock_action_hooks'][ $tag ] ) ) {
		ksort( $GLOBALS['wp_mock_action_hooks'][ $tag ] );
		foreach ( $GLOBALS['wp_mock_action_hooks'][ $tag ] as $hooks ) {
			foreach ( $hooks as $hook ) {
				$slice = array_slice( $action_args, 0, max( 0, (int) $hook['accepted_args'] ) );
				call_user_func_array( $hook['callback'], $slice );
			}
		}
	}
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

function add_action( $tag, $callback, $priority = 10, $accepted_args = 4 ) {
	$GLOBALS['wp_mock_action_hooks'][ $tag ][ (int) $priority ][] = array(
		'callback'      => $callback,
		'accepted_args' => (int) $accepted_args,
	);
	return true;
}

$passed = 0;
$failed = 0;

function reset_agent_cli_mocks() {
	$GLOBALS['wp_mock_options']      = array();
	$GLOBALS['wp_mock_transients']   = array();
	$GLOBALS['wp_mock_http_log']     = array();
	$GLOBALS['wp_mock_http_fn']      = null;
	$GLOBALS['wp_mock_abilities']    = array();
	$GLOBALS['wp_mock_actions']      = array();
	$GLOBALS['wp_mock_action_calls'] = array();
	$GLOBALS['wp_mock_action_hooks'] = array();
	$GLOBALS['wp_mock_filters']      = array();
	$GLOBALS['wp_mock_can_manage']   = true;
	$GLOBALS['wp_cli_lines']         = array();
	$GLOBALS['wp_cli_successes']     = array();
	$GLOBALS['wp_cli_errors']        = array();
	$_POST                           = array();
	unset(
		$_SERVER['HTTP_X_WORDYEAH_AGENT_PASS'],
		$_SERVER['HTTP_SIGNATURE_INPUT'],
		$_SERVER['HTTP_SIGNATURE'],
		$_SERVER['HTTP_SIGNATURE_AGENT']
	);
}

function ag_assert_true( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
		echo "[PASS] {$label}\n";
	} else {
		$failed++;
		echo "[FAIL] {$label}\n";
	}
}

function ag_assert_same( $expected, $actual, $label ) {
	ag_assert_true(
		$expected === $actual,
		$label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')'
	);
}

$plugin = WPCaptcha_Plugin::instance();

// -----------------------------------------------------------------------------
// Section 1: X-WordYeah-Agent-Pass passthrough with empty PoW token.
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_shop_01',
	'wordyeah_secret_key' => 'wy_sk_super_secret_agent_test_8899',
) );

$sample_passport = 'wy_ap_v1.eyJhZ2VudF9pZCI6IndlbnBhaS1vcmRlci1zeW5jIn0.c2lnbmF0dXJlX2J5dGVzX2RlbW8';

$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'success'        => true,
			'verified'       => true,
			'principal_type' => 'verified_agent',
			'agent_id'       => 'wenpai-order-sync',
			'auth_method'    => 'agent_passport_v1',
			'solve_anomaly'  => false,
		) ),
	);
};

$agent_res = $plugin->engine_manager->verify( '', array(
	'action'  => 'woocommerce_checkout',
	'headers' => array(
		'X-WordYeah-Agent-Pass' => $sample_passport,
	),
) );

ag_assert_same( true, $agent_res['success'], 'G1.1 Agent Passport empty-token verify succeeds' );
ag_assert_same( 'verified_agent', $agent_res['principal_type'], 'G1.2 principal_type is verified_agent' );
ag_assert_same( 'wenpai-order-sync', $agent_res['agent_id'], 'G1.3 agent_id is wenpai-order-sync' );
ag_assert_same( 'agent_passport_v1', $agent_res['auth_method'], 'G1.4 auth_method is agent_passport_v1' );
ag_assert_same( false, $agent_res['solve_anomaly'], 'G1.5 solve_anomaly is boolean false' );
ag_assert_same(
	$sample_passport,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['X-WordYeah-Agent-Pass'],
	'G1.6 X-WordYeah-Agent-Pass header forwarded cleanly to /v1/siteverify'
);

// Also verify $_SERVER['HTTP_X_WORDYEAH_AGENT_PASS'] detection via public wpcaptcha_verify_token('').
$GLOBALS['wp_mock_http_log']           = array();
$_SERVER['HTTP_X_WORDYEAH_AGENT_PASS'] = $sample_passport;
$server_agent_ok                       = wpcaptcha_verify_token( '' );
ag_assert_same( true, $server_agent_ok, 'G1.7 $_SERVER HTTP_X_WORDYEAH_AGENT_PASS allows empty-token wpcaptcha_verify_token' );
ag_assert_same(
	$sample_passport,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['X-WordYeah-Agent-Pass'],
	'G1.8 $_SERVER passport forwarded in X-WordYeah-Agent-Pass header'
);

// Malformed non-wy_ap_v1 header with empty token must NOT bypass missing_token check.
unset( $_SERVER['HTTP_X_WORDYEAH_AGENT_PASS'] );
$GLOBALS['wp_mock_http_log'] = array();
$bad_hdr_res                 = $plugin->engine_manager->verify( '', array(
	'headers' => array( 'X-WordYeah-Agent-Pass' => 'bearer_not_a_passport' ),
) );
ag_assert_same( false, $bad_hdr_res['success'], 'G1.9 Non-wy_ap_v1 header with empty token rejected locally' );
ag_assert_same( 'missing_token', $bad_hdr_res['error_code'], 'G1.10 Non-wy_ap_v1 empty token returns missing_token' );
ag_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'G1.11 Zero upstream calls on non-wy_ap_v1 empty token' );

// Passport secret scrubbing if upstream echoes raw passport token in error.
$GLOBALS['wp_mock_http_fn'] = function () use ( $sample_passport ) {
	return array(
		'response' => array( 'code' => 401 ),
		'body'     => json_encode( array(
			'success'        => false,
			'error'          => 'Passport rejected: ' . $sample_passport,
			'principal_type' => 'unknown_bot',
		) ),
	);
};
$err_passport = wpcaptcha_verify_token( '', array(
	'headers' => array( 'X-WordYeah-Agent-Pass' => $sample_passport ),
) );
ag_assert_true( is_wp_error( $err_passport ), 'G1.12 Rejected passport returns WP_Error' );
ag_assert_true(
	false === strpos( $err_passport->get_error_message(), $sample_passport ),
	'G1.13 Raw Agent Passport token scrubbed from WP_Error message'
);

// -----------------------------------------------------------------------------
// Section 2: RFC 9421 (Signature-Input + Signature) header passthrough.
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_rfc9421',
	'wordyeah_secret_key' => 'wy_sk_rfc9421_secret_001122',
) );

$sig_input = 'sig1=("@method" "@authority" "@path");created=1796518000;keyid="agk_ed25519_01";alg="ed25519"';
$sig_val   = 'sig1=:dGVzdF9yZmM5NDIxX2VkMjU1MTlfc2lnbmF0dXJlX3ZhbHVl:;';

$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'success'        => true,
			'principal_type' => 'verified_agent',
			'agent_id'       => 'wenpai-rfc9421-crawler',
			'auth_method'    => 'rfc9421_ed25519',
		) ),
	);
};

$rfc_res = $plugin->engine_manager->verify( '', array(
	'headers' => array(
		'Signature-Input' => $sig_input,
		'Signature'       => $sig_val,
	),
) );
ag_assert_same( true, $rfc_res['success'], 'G2.1 RFC 9421 empty-token verify succeeds' );
ag_assert_same( 'verified_agent', $rfc_res['principal_type'], 'G2.2 RFC 9421 principal_type is verified_agent' );
ag_assert_same( 'wenpai-rfc9421-crawler', $rfc_res['agent_id'], 'G2.3 RFC 9421 agent_id parsed' );
ag_assert_same( 'rfc9421_ed25519', $rfc_res['auth_method'], 'G2.4 RFC 9421 auth_method parsed' );
ag_assert_same(
	$sig_input,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['Signature-Input'],
	'G2.5 Signature-Input header forwarded to /v1/siteverify'
);
ag_assert_same(
	$sig_val,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['Signature'],
	'G2.6 Signature header forwarded to /v1/siteverify'
);

// RFC 9421 via $_SERVER HTTP_SIGNATURE_INPUT + HTTP_SIGNATURE.
$GLOBALS['wp_mock_http_log']      = array();
$_SERVER['HTTP_SIGNATURE_INPUT']  = $sig_input;
$_SERVER['HTTP_SIGNATURE']        = $sig_val;
$rfc_server_ok                    = wpcaptcha_verify_token( '' );
ag_assert_same( true, $rfc_server_ok, 'G2.7 $_SERVER RFC 9421 headers pass wpcaptcha_verify_token with empty token' );
ag_assert_same(
	$sig_input,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['Signature-Input'],
	'G2.8 $_SERVER HTTP_SIGNATURE_INPUT forwarded cleanly'
);

// Half RFC 9421 (Signature-Input without Signature) must NOT bypass missing_token.
unset( $_SERVER['HTTP_SIGNATURE'] );
$GLOBALS['wp_mock_http_log'] = array();
$half_rfc                    = $plugin->engine_manager->verify( '' );
ag_assert_same( false, $half_rfc['success'], 'G2.9 Incomplete RFC 9421 headers rejected when token empty' );
ag_assert_same( 'missing_token', $half_rfc['error_code'], 'G2.10 Incomplete RFC 9421 returns missing_token' );
ag_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'G2.11 Zero upstream calls on incomplete RFC 9421' );

// -----------------------------------------------------------------------------
// Section 3: wpcaptcha_allow_verified_agent filter & wpcaptcha_agent_verified action.
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_hooks',
	'wordyeah_secret_key' => 'wy_sk_hooks_secret_334455',
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'success'        => true,
			'principal_type' => 'verified_agent',
			'agent_id'       => 'wenpai-order-sync',
			'auth_method'    => 'agent_passport_v1',
		) ),
	);
};

$captured_action = null;
add_action(
	'wpcaptcha_agent_verified',
	function ( $agent_id, $result, $context ) use ( &$captured_action ) {
		$captured_action = array(
			'agent_id' => $agent_id,
			'result'   => $result,
			'context'  => $context,
		);
	},
	10,
	3
);

$allow_ctx = array(
	'action'  => 'rest_order_sync',
	'headers' => array( 'X-WordYeah-Agent-Pass' => $sample_passport ),
);
$allow_ok  = wpcaptcha_verify_token( '', $allow_ctx );
ag_assert_same( true, $allow_ok, 'G3.1 Default wpcaptcha_allow_verified_agent=true allows verified agent' );
ag_assert_true( is_array( $captured_action ), 'G3.2 wpcaptcha_agent_verified action fired when agent allowed' );
ag_assert_same( 'wenpai-order-sync', $captured_action['agent_id'], 'G3.3 Action received agent_id=wenpai-order-sync' );
ag_assert_same( 'agent_passport_v1', $captured_action['result']['auth_method'], 'G3.4 Action received full verification result array' );
ag_assert_same( 'rest_order_sync', $captured_action['context']['action'], 'G3.5 Action received caller context' );

// Now register filter returning false to block verified agent by site policy.
$captured_action     = null;
$filter_seen_agent   = '';
add_filter(
	'wpcaptcha_allow_verified_agent',
	function ( $allow, $agent_id, $result, $context ) use ( &$filter_seen_agent ) {
		$filter_seen_agent = $agent_id;
		if ( 'checkout_submit' === ( isset( $context['action'] ) ? $context['action'] : '' ) ) {
			return false;
		}
		return $allow;
	},
	10,
	4
);

$block_ctx = array(
	'action'  => 'checkout_submit',
	'headers' => array( 'X-WordYeah-Agent-Pass' => $sample_passport ),
);
$direct_block = $plugin->engine_manager->verify( '', $block_ctx );
ag_assert_same( 'wenpai-order-sync', $filter_seen_agent, 'G3.6 Filter received verified agent_id' );
ag_assert_same( false, $direct_block['success'], 'G3.7 Manager::verify turns success into false when filter blocks' );
ag_assert_same( 'agent_blocked_by_filter', $direct_block['error_code'], 'G3.8 Manager::verify sets error_code=agent_blocked_by_filter' );
ag_assert_same(
	'Verified AI agent blocked by site policy filter.',
	$direct_block['error_message'],
	'G3.9 Manager::verify sets exact policy error message'
);
ag_assert_same( null, $captured_action, 'G3.10 wpcaptcha_agent_verified action NOT fired when filter blocks' );

$wp_err_block = wpcaptcha_verify_token( '', $block_ctx );
ag_assert_true( is_wp_error( $wp_err_block ), 'G3.11 wpcaptcha_verify_token returns WP_Error when filter blocks agent' );
ag_assert_same(
	'wpcaptcha_agent_blocked_by_filter',
	$wp_err_block->get_error_code(),
	'G3.12 WP_Error code is wpcaptcha_agent_blocked_by_filter'
);
ag_assert_same(
	false,
	$plugin->engine_manager->is_circuit_open( 'wordyeah' ),
	'G3.13 Blocking verified agent by policy never trips upstream circuit breaker'
);

// -----------------------------------------------------------------------------
// Section 4: Human PoW defaults & solve_anomaly propagation.
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_anomaly',
	'wordyeah_secret_key' => 'wy_sk_anomaly_secret_556677',
) );

$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'success'       => true,
			'provider'      => 'wordyeah-pow-v2',
			'solve_anomaly' => true,
		) ),
	);
};

$human_anom = $plugin->engine_manager->verify( 'pow_token_fast_farm_01' );
ag_assert_same( true, $human_anom['success'], 'G4.1 Verified PoW with solve_anomaly succeeds' );
ag_assert_same( 'human', $human_anom['principal_type'], 'G4.2 Verified PoW defaults principal_type to human' );
ag_assert_same( '', $human_anom['agent_id'], 'G4.3 Human verification has empty agent_id' );
ag_assert_same( 'wordyeah-pow-v2', $human_anom['auth_method'], 'G4.4 Human verification populates auth_method from provider' );
ag_assert_same( true, $human_anom['solve_anomaly'], 'G4.5 solve_anomaly=true propagated cleanly as bool' );

// -----------------------------------------------------------------------------
// Section 5: One-Command WP-CLI Setup (WPCaptcha_CLI::run_setup & wp wpcaptcha setup).
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$raw_setup_secret = 'wy_sk_LIVE_CLI_SETUP_DO_NOT_LEAK_998877';

$cn_report = WPCaptcha_CLI::run_setup( array(
	'sitekey'  => 'wy_pk_cn_prod_001',
	'secret'   => $raw_setup_secret,
	'node'     => 'cn',
	'provider' => 'wordyeah-pow-v2',
	'forms'    => 'login,register,comment,woocommerce,cf7,wpforms,elementor',
) );

ag_assert_same( true, $cn_report['ok'], 'G5.1 Valid CN setup returns ok=true' );
ag_assert_same( 'wordyeah', $cn_report['primary_engine'], 'G5.2 CN setup sets primary_engine=wordyeah' );
ag_assert_same( 'cn', $cn_report['node'], 'G5.3 CN setup sets node=cn' );
ag_assert_same( 'wordyeah-pow-v2', $cn_report['provider'], 'G5.4 CN setup sets provider=wordyeah-pow-v2' );
ag_assert_same(
	'https://captcha.wenpai.net/v1/public/challenge/issue',
	$plugin->options->get( 'wordyeah_endpoint' ),
	'G5.5 CN setup persists primary issue endpoint (captcha.wenpai.net)'
);
ag_assert_same(
	'https://captcha.wenpai.net/v1/public/challenge/issue',
	$plugin->options->get( 'wordyeah_issue_endpoint' ),
	'G5.6 CN setup persists wordyeah_issue_endpoint'
);
ag_assert_same(
	'https://captcha.wuyan.org/v1/public/challenge/issue',
	$plugin->options->get( 'wordyeah_fallback_endpoint' ),
	'G5.7 CN setup sets automatic fallback issue endpoint (captcha.wuyan.org)'
);
ag_assert_same(
	'https://captcha.wenpai.net/v1/siteverify',
	$plugin->options->get( 'wordyeah_verify_endpoint' ),
	'G5.8 CN setup persists primary verify endpoint'
);
ag_assert_same(
	'https://captcha.wuyan.org/v1/siteverify',
	$plugin->options->get( 'wordyeah_fallback_verify_endpoint' ),
	'G5.9 CN setup sets automatic fallback verify endpoint'
);
ag_assert_same(
	'https://captcha.wenpai.net/v1/public/widget.js',
	$plugin->options->get( 'wordyeah_widget_url' ),
	'G5.10 CN setup persists primary widget.js URL'
);
ag_assert_same(
	array( 'login', 'register', 'comment', 'woocommerce', 'cf7', 'wpforms', 'elementor' ),
	$plugin->options->get( 'enabled_forms' ),
	'G5.11 CN setup persists parsed enabled_forms CSV'
);
ag_assert_same( $raw_setup_secret, $plugin->options->get( 'wordyeah_secret_key' ), 'G5.12 Raw secret persisted in options storage' );
ag_assert_true(
	false === strpos( json_encode( $cn_report ), $raw_setup_secret ),
	'G5.13 Raw secret NEVER appears anywhere in run_setup() report'
);
ag_assert_same(
	WPCaptcha_Options::mask_secret( $raw_setup_secret ),
	$cn_report['masked_secret'],
	'G5.14 run_setup() returns masked_secret matching WPCaptcha_Options::mask_secret'
);

// Test Global node setup via CLI instance (JSON and Table output secret redaction).
$cli            = new WPCaptcha_CLI();
$raw_glb_secret = 'wy_sk_GLOBAL_EDGE_SECRET_44556677';
$glb_report     = $cli->setup(
	array(),
	array(
		'sitekey'  => 'wy_pk_global_prod_002',
		'secret'   => $raw_glb_secret,
		'node'     => 'global',
		'provider' => 'altcha-sha256-v1',
		'format'   => 'json',
	)
);
ag_assert_same( true, $glb_report['ok'], 'G5.15 Valid Global setup via CLI->setup() returns ok=true' );
ag_assert_same(
	'https://captcha.wuyan.org/v1/siteverify',
	$plugin->options->get( 'wordyeah_verify_endpoint' ),
	'G5.16 Global setup sets primary verify endpoint to captcha.wuyan.org'
);
ag_assert_same(
	'https://captcha.wenpai.net/v1/siteverify',
	$plugin->options->get( 'wordyeah_fallback_verify_endpoint' ),
	'G5.17 Global setup sets automatic fallback verify endpoint to captcha.wenpai.net'
);
ag_assert_same(
	'https://captcha.wuyan.org/v1/public/widget.js',
	$plugin->options->get( 'wordyeah_widget_url' ),
	'G5.18 Global setup sets widget URL to captcha.wuyan.org'
);
ag_assert_same(
	'altcha-sha256-v1',
	$plugin->options->get( 'wordyeah_provider' ),
	'G5.19 Global setup persists provider=altcha-sha256-v1'
);

$cli->setup(
	array(),
	array(
		'sitekey'  => 'wy_pk_global_prod_002',
		'secret'   => $raw_glb_secret,
		'node'     => 'global',
		'provider' => 'cap-sha256-v1',
		'format'   => 'table',
	)
);
$all_cli_output = implode( "\n", $GLOBALS['wp_cli_lines'] );
ag_assert_true(
	false === strpos( $all_cli_output, $raw_glb_secret ),
	'G5.20 Raw secret NEVER printed in CLI json or table output'
);

// Validation rejections: missing/invalid sitekey, secret prefix swap, missing secret, bad node/provider/forms.
$err_no_pk = WPCaptcha_CLI::run_setup( array( 'secret' => 'wy_sk_valid_secret_12345' ) );
ag_assert_same( false, $err_no_pk['ok'], 'G5.21 Missing sitekey rejected' );
ag_assert_same( 'missing_sitekey', $err_no_pk['error_code'], 'G5.22 Missing sitekey error_code is missing_sitekey' );

$err_swapped = WPCaptcha_CLI::run_setup( array(
	'sitekey' => 'wy_sk_accidentally_pasted_secret',
	'secret'  => 'wy_sk_valid_secret_12345',
) );
ag_assert_same( false, $err_swapped['ok'], 'G5.23 Secret prefix passed as --sitekey rejected' );
ag_assert_same( 'invalid_sitekey', $err_swapped['error_code'], 'G5.24 Swapped secret error_code is invalid_sitekey' );

$err_bad_charset = WPCaptcha_CLI::run_setup( array(
	'sitekey' => 'wy_pk_<script>alert(1)</script>',
	'secret'  => 'wy_sk_valid_secret_12345',
) );
ag_assert_same( false, $err_bad_charset['ok'], 'G5.25 Unsafe charset in --sitekey rejected' );

$err_no_sk = WPCaptcha_CLI::run_setup( array( 'sitekey' => 'wy_pk_valid_001', 'secret' => '   ' ) );
ag_assert_same( false, $err_no_sk['ok'], 'G5.26 Empty --secret rejected' );
ag_assert_same( 'missing_secret', $err_no_sk['error_code'], 'G5.27 Empty secret error_code is missing_secret' );

$err_bad_node = WPCaptcha_CLI::run_setup( array(
	'sitekey' => 'wy_pk_valid_001',
	'secret'  => 'wy_sk_valid_secret_12345',
	'node'    => 'mars',
) );
ag_assert_same( false, $err_bad_node['ok'], 'G5.28 Unknown --node rejected' );
ag_assert_same( 'invalid_node', $err_bad_node['error_code'], 'G5.29 Unknown node error_code is invalid_node' );

$err_bad_prov = WPCaptcha_CLI::run_setup( array(
	'sitekey'  => 'wy_pk_valid_001',
	'secret'   => 'wy_sk_valid_secret_12345',
	'provider' => 'md5-broken',
) );
ag_assert_same( false, $err_bad_prov['ok'], 'G5.30 Unknown --provider rejected' );
ag_assert_same( 'invalid_provider', $err_bad_prov['error_code'], 'G5.31 Unknown provider error_code is invalid_provider' );

$err_bad_forms = WPCaptcha_CLI::run_setup( array(
	'sitekey' => 'wy_pk_valid_001',
	'secret'  => 'wy_sk_valid_secret_12345',
	'forms'   => 'login,unknown_plugin_xyz',
) );
ag_assert_same( false, $err_bad_forms['ok'], 'G5.32 Unknown form slug in --forms rejected' );
ag_assert_same( 'invalid_forms', $err_bad_forms['error_code'], 'G5.33 Unknown form slug error_code is invalid_forms' );

// -----------------------------------------------------------------------------
// Section 6: WordPress Abilities API (wpcaptcha/configure-wordyeah).
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
WPCaptcha_Abilities::register_abilities();

ag_assert_true(
	isset( $GLOBALS['wp_mock_abilities']['wpcaptcha/configure-wordyeah'] ),
	'G6.1 Registers wpcaptcha/configure-wordyeah ability'
);

$cfg_ability = $GLOBALS['wp_mock_abilities']['wpcaptcha/configure-wordyeah'];
ag_assert_same(
	array( 'WPCaptcha_Abilities', 'can_manage' ),
	$cfg_ability['permission_callback'],
	'G6.2 wpcaptcha/configure-wordyeah requires can_manage permission_callback'
);

$ability_secret = 'wy_sk_ABILITY_SECRET_DO_NOT_EXPOSE_123456';
$ability_res    = call_user_func(
	$cfg_ability['execute_callback'],
	array(
		'sitekey'  => 'wy_pk_ability_site_01',
		'secret'   => $ability_secret,
		'node'     => 'cn',
		'provider' => 'wordyeah-pow-v2',
		'forms'    => 'login,woocommerce',
	)
);
ag_assert_same( true, $ability_res['ok'], 'G6.3 Authorized configure-wordyeah ability execution succeeds' );
ag_assert_same( 'wy_pk_ability_site_01', $plugin->options->get( 'wordyeah_site_key' ), 'G6.4 Ability persists sitekey' );
ag_assert_true(
	false === strpos( json_encode( $ability_res ), $ability_secret ),
	'G6.5 Ability response masks secret completely'
);

// Unauthorized user must be denied.
$GLOBALS['wp_mock_can_manage'] = false;
ag_assert_same( false, call_user_func( $cfg_ability['permission_callback'] ), 'G6.6 Permission callback denies non-admin' );
$denied_res = WPCaptcha_Abilities::execute_configure_wordyeah( array(
	'sitekey' => 'wy_pk_unauth',
	'secret'  => 'wy_sk_unauth_secret_123456',
) );
ag_assert_same( false, $denied_res['ok'], 'G6.7 execute_configure_wordyeah enforces manage_options capability' );
ag_assert_same( 'forbidden', $denied_res['error_code'], 'G6.8 Unauthorized call returns error_code=forbidden' );

// -----------------------------------------------------------------------------
// Section 7: Wave 3C Semantic action Binding & Federated RFC 9421 Signature-Agent.
// -----------------------------------------------------------------------------
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_wave3c_01',
	'wordyeah_secret_key' => 'wy_sk_wave3c_secret_1122334455',
	'wordyeah_endpoint'   => 'https://captcha.wenpai.net/v1/public/challenge/issue',
) );

// 7.1 Widget data-action output, priority (action > scene), charset filtering, max 64 chars, and empty omission.
$html_login = wpcaptcha_render_widget( array( 'action' => 'wp_login' ) );
ag_assert_true(
	false !== strpos( $html_login, 'data-action="wp_login"' ),
	'G7.1 WordYeah widget outputs data-action="wp_login"'
);

$html_woo = wpcaptcha_render_widget( array(
	'scene'  => 'woocommerce_checkout',
	'action' => 'woo_checkout',
) );
ag_assert_true(
	false !== strpos( $html_woo, 'data-action="woo_checkout"' ),
	'G7.2 WordYeah widget prefers action over scene (woo_checkout)'
);

$html_scene_fallback = wpcaptcha_render_widget( array( 'scene' => 'cf7_submit' ) );
ag_assert_true(
	false !== strpos( $html_scene_fallback, 'data-action="cf7_submit"' ),
	'G7.3 WordYeah widget falls back to scene when action is absent'
);

$dirty_action = 'wp_login"><script>alert(1)</script> ' . str_repeat( 'z', 80 );
$html_dirty   = wpcaptcha_render_widget( array( 'action' => $dirty_action ) );
preg_match( '/data-action="([^"]*)"/', $html_dirty, $act_match );
$rendered_act = isset( $act_match[1] ) ? $act_match[1] : '';
ag_assert_same( 64, strlen( $rendered_act ), 'G7.4 Sanitized data-action is capped at 64 characters' );
ag_assert_same(
	1,
	preg_match( '/^[a-zA-Z0-9._:-]{1,64}$/', $rendered_act ),
	'G7.5 Sanitized data-action strictly retains [a-zA-Z0-9._:-]'
);

$html_allowed_punct = wpcaptcha_render_widget( array( 'action' => 'order:pay-v1.2_fast' ) );
ag_assert_true(
	false !== strpos( $html_allowed_punct, 'data-action="order:pay-v1.2_fast"' ),
	'G7.6 WordYeah widget preserves allowed [._:-] action characters'
);

$html_no_action = wpcaptcha_render_widget();
ag_assert_true(
	false === strpos( $html_no_action, 'data-action=' ),
	'G7.7 WordYeah widget omits data-action when neither action nor scene is set'
);

$html_invalid_only = wpcaptcha_render_widget( array( 'action' => '   $$$@@@   ' ) );
ag_assert_true(
	false === strpos( $html_invalid_only, 'data-action=' ),
	'G7.8 WordYeah widget omits data-action when action sanitizes to empty'
);

// 7.2 /v1/siteverify expected_action payload & legacy empty-action backward compatibility.
$GLOBALS['wp_mock_http_log'] = array();
$GLOBALS['wp_mock_http_fn']  = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'success' => true ) ),
	);
};

$ok_act = wpcaptcha_verify_token( 'wy_tok_login_01', array( 'action' => 'wp_login' ) );
ag_assert_same( true, $ok_act, 'G7.9 Verify with action=wp_login succeeds' );
$body_act = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
ag_assert_same( 'wp_login', $body_act['expected_action'], 'G7.10 /v1/siteverify body includes expected_action=wp_login' );

$GLOBALS['wp_mock_http_log'] = array();
$ok_scene = wpcaptcha_verify_token( 'wy_tok_woo_01', array(
	'scene'  => 'woocommerce_checkout',
	'action' => 'woo_checkout',
) );
ag_assert_same( true, $ok_scene, 'G7.11 Verify with scene+action succeeds' );
$body_scene = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
ag_assert_same( 'woo_checkout', $body_scene['expected_action'], 'G7.12 /v1/siteverify expected_action prioritizes action over scene' );

$GLOBALS['wp_mock_http_log'] = array();
$ok_scene_only = wpcaptcha_verify_token( 'wy_tok_scene_only', array( 'scene' => 'wpforms_submit' ) );
ag_assert_same( true, $ok_scene_only, 'G7.13 Verify with scene fallback succeeds' );
$body_scene_only = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
ag_assert_same( 'wpforms_submit', $body_scene_only['expected_action'], 'G7.14 /v1/siteverify expected_action falls back to scene' );

$GLOBALS['wp_mock_http_log'] = array();
$ok_legacy = wpcaptcha_verify_token( 'wy_tok_legacy_no_action' );
ag_assert_same( true, $ok_legacy, 'G7.15 Legacy verify without action succeeds' );
$body_legacy = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
ag_assert_true(
	! array_key_exists( 'expected_action', $body_legacy ) && ! array_key_exists( 'action', $body_legacy ),
	'G7.16 Legacy verify omits expected_action and action when context has neither'
);

// End-to-end Integration Manager -> Interop -> Engine Manager -> WordYeah check
// (disable WP_CLI auto-bypass via wpcaptcha_bypass_request filter to simulate HTTP form flow).
if ( null !== $plugin->integration_manager ) {
	add_filter(
		'wpcaptcha_bypass_request',
		function () {
			return false;
		},
		10,
		2
	);
	$GLOBALS['wp_mock_http_log'] = array();
	$e2e_html = $plugin->integration_manager->render_widget( array(
		'scene'  => 'wp_comments',
		'action' => 'wp_comment',
	) );
	ag_assert_true(
		false !== strpos( $e2e_html, 'data-action="wp_comment"' ),
		'G7.17 Integration Manager + Engine Manager renders data-action="wp_comment"'
	);

	$e2e_ver = $plugin->integration_manager->verify_request(
		array(
			'scene'  => 'wp_comments',
			'action' => 'wp_comment',
		),
		'wy_tok_comment_e2e'
	);
	ag_assert_same( true, $e2e_ver, 'G7.18 Integration Manager + Engine Manager verify_request succeeds' );
	$body_e2e = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
	ag_assert_same( 'wp_comment', $body_e2e['expected_action'], 'G7.19 Integration Manager forwards expected_action=wp_comment to /v1/siteverify' );
}

// 7.3 Federated RFC 9421 Signature-Agent header passthrough & CRLF injection sanitization.
reset_agent_cli_mocks();
$plugin->options->update( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'wy_pk_fed_rfc9421',
	'wordyeah_secret_key' => 'wy_sk_fed_rfc9421_secret_667788',
) );

$fed_sig_input = 'sig1=("@method" "@authority" "@path");created=1796520000;keyid="fed_ed25519_k1";alg="ed25519"';
$fed_sig_val   = 'sig1=:ZmVkZXJhdGVkX3JmYzk0MjFfc2lnbmF0dXJlX2J5dGVz:;';
$fed_sig_agent = '"https://agent-dir.example.com"';

$GLOBALS['wp_mock_http_fn'] = function () {
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array(
			'success'        => true,
			'principal_type' => 'verified_agent',
			'agent_id'       => 'https://agent-dir.example.com',
			'auth_method'    => 'rfc9421_federated',
		) ),
	);
};

$fed_res = $plugin->engine_manager->verify( '', array(
	'action'  => 'woo_checkout',
	'headers' => array(
		'Signature-Input' => $fed_sig_input,
		'Signature'       => $fed_sig_val,
		'Signature-Agent' => $fed_sig_agent,
	),
) );
ag_assert_same( true, $fed_res['success'], 'G7.20 Federated RFC 9421 empty-token verify succeeds' );
ag_assert_same( 'rfc9421_federated', $fed_res['auth_method'], 'G7.21 Federated RFC 9421 auth_method parsed' );
ag_assert_same(
	$fed_sig_agent,
	$GLOBALS['wp_mock_http_log'][0]['args']['headers']['Signature-Agent'],
	'G7.22 Signature-Agent header forwarded cleanly from context headers'
);
$fed_body = json_decode( $GLOBALS['wp_mock_http_log'][0]['args']['body'], true );
ag_assert_same( 'woo_checkout', $fed_body['expected_action'], 'G7.23 Federated RFC 9421 verify carries expected_action=woo_checkout' );

// $_SERVER HTTP_SIGNATURE_AGENT passthrough + CRLF injection defense.
$GLOBALS['wp_mock_http_log']      = array();
$_SERVER['HTTP_SIGNATURE_INPUT']  = $fed_sig_input;
$_SERVER['HTTP_SIGNATURE']        = $fed_sig_val;
$_SERVER['HTTP_SIGNATURE_AGENT']  = "  \"https://agent-dir.example.com\"\r\nX-Injected-Header: evil\n\0  ";

$crlf_ok = wpcaptcha_verify_token( '', array( 'action' => 'wp_comment' ) );
ag_assert_same( true, $crlf_ok, 'G7.24 $_SERVER HTTP_SIGNATURE_AGENT with RFC 9421 passes verify' );
$sent_headers   = $GLOBALS['wp_mock_http_log'][0]['args']['headers'];
$sent_sig_agent = isset( $sent_headers['Signature-Agent'] ) ? $sent_headers['Signature-Agent'] : '';
ag_assert_true( '' !== $sent_sig_agent, 'G7.25 $_SERVER HTTP_SIGNATURE_AGENT forwarded as Signature-Agent' );
ag_assert_true(
	false === strpos( $sent_sig_agent, "\r" )
	&& false === strpos( $sent_sig_agent, "\n" )
	&& false === strpos( $sent_sig_agent, "\0" ),
	'G7.26 CRLF and NUL bytes stripped from forwarded Signature-Agent header'
);
ag_assert_true(
	! isset( $sent_headers['X-Injected-Header'] ),
	'G7.27 CRLF injection cannot smuggle extra HTTP headers'
);

// Signature-Agent alone without Signature-Input/Signature must NOT bypass missing_token.
unset( $_SERVER['HTTP_SIGNATURE_INPUT'], $_SERVER['HTTP_SIGNATURE'] );
$_SERVER['HTTP_SIGNATURE_AGENT'] = $fed_sig_agent;
$GLOBALS['wp_mock_http_log']     = array();
$only_agent_hdr                  = $plugin->engine_manager->verify( '' );
ag_assert_same( false, $only_agent_hdr['success'], 'G7.28 Signature-Agent alone rejected when token is empty' );
ag_assert_same( 'missing_token', $only_agent_hdr['error_code'], 'G7.29 Signature-Agent alone returns missing_token' );
ag_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'G7.30 Zero upstream HTTP calls when only Signature-Agent present' );

// Oversized >16 KB Signature-Agent rejected locally.
$_SERVER['HTTP_SIGNATURE_INPUT'] = $fed_sig_input;
$_SERVER['HTTP_SIGNATURE']       = $fed_sig_val;
$_SERVER['HTTP_SIGNATURE_AGENT'] = str_repeat( 'A', WPCaptcha_Engine_WordYeah::MAX_TOKEN_BYTES + 10 );
$GLOBALS['wp_mock_http_log']     = array();
$oversized_agent_hdr             = $plugin->engine_manager->verify( '' );
ag_assert_same( false, $oversized_agent_hdr['success'], 'G7.31 Oversized Signature-Agent rejected locally' );
ag_assert_same( 'token_too_large', $oversized_agent_hdr['error_code'], 'G7.32 Oversized Signature-Agent returns token_too_large' );
ag_assert_same( 0, count( $GLOBALS['wp_mock_http_log'] ), 'G7.33 Zero upstream calls on oversized Signature-Agent' );
unset( $_SERVER['HTTP_SIGNATURE_INPUT'], $_SERVER['HTTP_SIGNATURE'], $_SERVER['HTTP_SIGNATURE_AGENT'] );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
