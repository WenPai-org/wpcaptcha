<?php
/**
 * Standalone PHP 7.4+ unit test suite for WPCaptcha Tier A Admin UI (Variant A).
 *
 * Run: php tests/test-admin.php
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
define( 'WPCAPTCHA_TESTING', true );

$GLOBALS['wp_mock_options']        = array();
$GLOBALS['wp_mock_transients']     = array();
$GLOBALS['wp_mock_http_log']       = array();
$GLOBALS['wp_mock_http_fn']        = null;
$GLOBALS['wp_mock_actions']        = array();
$GLOBALS['wp_mock_filters']        = array();
$GLOBALS['wp_mock_styles']         = array();
$GLOBALS['wp_mock_scripts']        = array();
$GLOBALS['wp_mock_options_pages']  = array();
$GLOBALS['wp_mock_submenu_pages']  = array();
$GLOBALS['wp_mock_can_manage']     = true;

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
function get_current_user_id() { return 1; }
function current_user_can( $cap ) { return 'manage_options' === $cap && ! empty( $GLOBALS['wp_mock_can_manage'] ); }
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['wp_mock_options'] ) ? $GLOBALS['wp_mock_options'][ $name ] : $default; }
function update_option( $name, $value ) { $GLOBALS['wp_mock_options'][ $name ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['wp_mock_transients'][ $key ] ); return true; }
function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['wp_mock_transients'][ $key ] = array( 'value' => $value, 'expires' => $expiration > 0 ? time() + (int) $expiration : 0 ); return true; }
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
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( $val ) { return is_string( $val ) ? stripslashes( $val ) : $val; }
function sanitize_key( $key ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_html_class( $cls ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $cls ); }
function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, (array) $args ); }
function checked( $checked, $current = true, $display = true ) {
	$res = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function disabled( $disabled, $current = true, $display = true ) {
	$res = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function selected( $selected, $current = true, $display = true ) {
	$res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function wp_kses( $string, $allowed_html ) { return (string) $string; }
function wp_kses_allowed_html( $context = '' ) { return array(); }
function wp_create_nonce( $action = -1 ) { return 'nonce_' . md5( (string) $action ); }
function wp_verify_nonce( $nonce, $action = -1 ) { return hash_equals( wp_create_nonce( $action ), (string) $nonce ) ? 1 : false; }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	if ( $display ) { echo $field; }
	return $field;
}
function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . ltrim( (string) $path, '/' ); }
function plugins_url( $path = '', $plugin = '' ) { return 'https://example.com/wp-content/plugins/wpcaptcha/' . ltrim( (string) $path, '/' ); }
function plugin_dir_url( $file ) { return 'https://example.com/wp-content/plugins/wpcaptcha/'; }
function add_query_arg( $args, $url ) { return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args ); }
function add_options_page( $page_title, $menu_title, $cap, $slug, $cb ) {
	$GLOBALS['wp_mock_options_pages'][ $slug ] = array( 'title' => $page_title, 'label' => $menu_title, 'cap' => $cap, 'cb' => $cb );
	return 'settings_page_' . $slug;
}
function add_submenu_page( $parent_slug, $page_title, $menu_title, $cap, $slug, $cb = '' ) {
	$GLOBALS['wp_mock_submenu_pages'][ $slug ] = array( 'parent' => $parent_slug, 'title' => $page_title, 'label' => $menu_title, 'cap' => $cap, 'cb' => $cb );
	return sanitize_key( $parent_slug ) . '_page_' . $slug;
}
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['wp_mock_styles'][ $handle ] = array( 'src' => $src, 'enqueued' => false ); }
function wp_enqueue_style( $handle ) { $GLOBALS['wp_mock_styles'][ $handle ]['enqueued'] = true; }
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $in_footer = false ) { $GLOBALS['wp_mock_scripts'][ $handle ] = array( 'src' => $src, 'enqueued' => false ); }
function wp_enqueue_script( $handle ) { $GLOBALS['wp_mock_scripts'][ $handle ]['enqueued'] = true; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['wp_mock_actions'][ $tag ][] = $cb; }
function add_filter( $tag, $cb, $prio = 10, $accepted_args = 1 ) {
	$GLOBALS['wp_mock_filters'][ $tag ][] = array( 'cb' => $cb, 'args' => (int) $accepted_args );
}
function remove_all_filters( $tag ) { unset( $GLOBALS['wp_mock_filters'][ $tag ] ); }
function has_filter( $tag, $cb = false ) { return ! empty( $GLOBALS['wp_mock_filters'][ $tag ] ); }
function do_action( $tag ) {}
function apply_filters( $tag, $value ) {
	if ( empty( $GLOBALS['wp_mock_filters'][ $tag ] ) || ! is_array( $GLOBALS['wp_mock_filters'][ $tag ] ) ) {
		return $value;
	}
	$args = func_get_args();
	array_shift( $args ); // Remove $tag.
	foreach ( $GLOBALS['wp_mock_filters'][ $tag ] as $entry ) {
		$cb = is_array( $entry ) && isset( $entry['cb'] ) ? $entry['cb'] : $entry;
		if ( is_callable( $cb ) ) {
			$max_args = is_array( $entry ) && isset( $entry['args'] ) ? max( 1, (int) $entry['args'] ) : count( $args );
			$args[0]  = call_user_func_array( $cb, array_slice( $args, 0, $max_args ) );
		}
	}
	return $args[0];
}
function wp_register_ability( $name, $config ) {}
function wp_salt( $scheme = 'auth' ) { return 'admin-test-salt-' . $scheme; }
function wp_remote_retrieve_response_code( $r ) { return isset( $r['response']['code'] ) ? (int) $r['response']['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? (string) $r['body'] : ''; }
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
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true}' );
}

require_once dirname( __DIR__ ) . '/wpcaptcha.php';
wenpai_admin_ui_boot();
wenpai_admin_ui_complete();

$plugin = WPCaptcha_Plugin::instance();
$admin  = $plugin->admin;

$passed = 0;
$failed = 0;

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

function render_tab( WPCaptcha_Admin $admin, $tab ) {
	ob_start();
	$admin->render_page( $tab );
	return (string) ob_get_clean();
}

// 1. Admin boot, menu registration, and kit asset loading.
assert_true( $admin instanceof WPCaptcha_Admin, 'A1.1 WPCaptcha_Plugin defensively instantiates WPCaptcha_Admin when is_admin()' );
$hook = $admin->register_menu();
assert_true( 'settings_page_wpcaptcha' === $hook, 'A1.2 Menu registered under Settings with slug wpcaptcha' );
$admin->enqueue_assets( $hook );
assert_true( ! empty( $GLOBALS['wp_mock_styles']['wenpai-admin-ui']['enqueued'] ), 'A1.3 Enqueues official wenpai-admin-ui stylesheet handle' );
assert_true( ! empty( $GLOBALS['wp_mock_scripts']['wenpai-admin-ui']['enqueued'] ), 'A1.4 Enqueues official wenpai-admin-ui script handle' );

// 2. Overview Empty / Unconfigured state.
$html_empty = render_tab( $admin, 'overview' );
assert_true( 1 === preg_match( '/class="[^"]*\bwenpai-app\b/', $html_empty ), 'A2.1 Overview renders .wenpai-app shell' );
assert_true( false !== strpos( $html_empty, '尚未配置验证码站点密钥' ), 'A2.2 Overview shows empty/unconfigured prompt when sitekey is unset' );
assert_true( false !== strpos( $html_empty, 'tab=engines' ), 'A2.3 Empty state links to engines tab' );

// 3. Configure secrets + real 7-day stats + ecosystem binding -> Normal state & zero secret leaks.
$raw_wy_secret = 'WY_SUPER_SECRET_RAW_998877';
$raw_ts_secret = 'TS_SUPER_SECRET_RAW_665544';
$raw_rc_secret = 'RC_SUPER_SECRET_RAW_332211';

$plugin->options->update( array(
	'primary_engine'       => 'wordyeah',
	'wordyeah_site_key'    => 'wy_live_site_01',
	'wordyeah_secret_key'  => $raw_wy_secret,
	'turnstile_site_key'   => 'ts_live_site_02',
	'turnstile_secret_key' => $raw_ts_secret,
	'recaptcha_site_key'   => 'rc_live_site_03',
	'recaptcha_secret_key' => $raw_rc_secret,
) );
update_option(
	WPCaptcha_Engine_Manager::DAILY_STATS_OPTION,
	array(
		gmdate( 'Y-m-d' ) => array( 'verified' => 321, 'blocked' => 19, 'fallback_triggered' => 4, 'failopen_passed' => 2 ),
	)
);
update_option(
	WPCaptcha_Ecosystem::SITE_BINDING_OPTION,
	array( 'site_id' => 'wpcy_site_8899', 'bound' => true, 'white_label' => false )
);

foreach ( array( 'overview', 'engines', 'forms', 'tools', 'help' ) as $tab_id ) {
	$html = render_tab( $admin, $tab_id );
	assert_true( 1 === preg_match( '/class="[^"]*\bwenpai-app\b/', $html ), "A3.{$tab_id}.1 Tab {$tab_id} renders .wenpai-app" );
	assert_true( false === strpos( $html, $raw_wy_secret ), "A3.{$tab_id}.2 Tab {$tab_id} leaks zero raw WordYeah secret" );
	assert_true( false === strpos( $html, $raw_ts_secret ), "A3.{$tab_id}.3 Tab {$tab_id} leaks zero raw Turnstile secret" );
	assert_true( false === strpos( $html, $raw_rc_secret ), "A3.{$tab_id}.4 Tab {$tab_id} leaks zero raw reCAPTCHA secret" );
	assert_true( false === strpos( $html, 'style=' ), "A3.{$tab_id}.5 Tab {$tab_id} has zero inline style= attributes" );
	assert_true( false === strpos( $html, 'form-table' ), "A3.{$tab_id}.6 Tab {$tab_id} has zero .form-table" );
	assert_true( false === strpos( $html, '—' ), "A3.{$tab_id}.7 Tab {$tab_id} has zero em-dashes" );
}

$html_normal = render_tab( $admin, 'overview' );
assert_true( false !== strpos( $html_normal, '321' ), 'A3.8 Overview renders real 7-day verified metric (321)' );
assert_true( false !== strpos( $html_normal, '已联动文派叶子' ) && false === strpos( $html_normal, 'wpcy_site_8899' ), 'A3.9 Overview shows clean Chinese site binding without raw Site ID leak' );
assert_true( false !== strpos( $html_normal, 'captcha.wenpai.net' ), 'A3.10 Overview displays primary node host' );
assert_true( false !== strpos( $html_normal, 'captcha.wuyan.org' ), 'A3.11 Overview displays secondary node host' );

// 4. Overview Circuit-Open / Degraded state.
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
assert_true( $plugin->engine_manager->is_circuit_open( 'wordyeah' ), 'A4.1 WordYeah circuit opened after 3 failures' );
$html_cb = render_tab( $admin, 'overview' );
assert_true( false !== strpos( $html_cb, '服务端熔断器已触发' ), 'A4.2 Overview renders Circuit-Open alert banner' );
assert_true( false !== strpos( $html_cb, 'tab=tools' ), 'A4.3 Circuit-Open state links to diagnostics tab' );

// 5. Security checks on POST handlers (nonce + capability).
$bad_nonce = $admin->handle_post_actions( array( 'wpcaptcha_action' => 'wpcaptcha_save_forms', '_wpnonce' => 'bad_nonce' ) );
assert_true( false === $bad_nonce['ok'] && 'invalid_nonce' === $bad_nonce['error'], 'A5.1 POST rejects invalid nonce' );

$GLOBALS['wp_mock_can_manage'] = false;
$forbidden = $admin->handle_post_actions( array( 'wpcaptcha_action' => 'wpcaptcha_save_forms', '_wpnonce' => wp_create_nonce( 'wpcaptcha_save_forms' ) ) );
assert_true( false === $forbidden['ok'] && 'forbidden' === $forbidden['error'], 'A5.2 POST rejects user without manage_options' );
$GLOBALS['wp_mock_can_manage'] = true;

// 6. Save engines: blank secret preserves stored secret; non-blank updates it.
$save_eng = $admin->handle_post_actions( array(
	'wpcaptcha_action'        => 'wpcaptcha_save_engines',
	'_wpnonce'                => wp_create_nonce( 'wpcaptcha_save_engines' ),
	'primary_engine'          => 'turnstile',
	'client_fallback'         => '1',
	'fail_open_l1'            => '1',
	'recaptcha_use_cn_mirror' => '1',
	'wordyeah_site_key'       => 'wy_live_site_01',
	'wordyeah_secret_key'     => '',
	'turnstile_site_key'      => 'ts_updated_site',
	'turnstile_secret_key'    => 'TS_NEW_SECRET_123456',
) );
assert_true( true === $save_eng['ok'], 'A6.1 Save engines succeeds with valid nonce' );
assert_true( 'turnstile' === $plugin->options->get( 'primary_engine' ), 'A6.2 Primary engine updated to turnstile' );
assert_true( $raw_wy_secret === $plugin->options->get( 'wordyeah_secret_key' ), 'A6.3 Leaving secret blank preserves existing stored secret' );
assert_true( 'TS_NEW_SECRET_123456' === $plugin->options->get( 'turnstile_secret_key' ), 'A6.4 Non-blank secret updates stored secret' );

// P1-7: Saving engines preserves CLI/uninstall/CF7 keys and persists recaptcha_mode + widget URL.
$plugin->options->update( array( 'keep_data_on_uninstall' => true, 'cf7_auto_inject' => false, 'wordyeah_provider' => 'altcha-sha256-v1' ) );
$save_eng2 = $admin->handle_post_actions( array(
	'wpcaptcha_action'    => 'wpcaptcha_save_engines',
	'_wpnonce'            => wp_create_nonce( 'wpcaptcha_save_engines' ),
	'primary_engine'      => 'turnstile',
	'client_fallback'     => '1',
	'fail_open_l1'        => '1',
	'recaptcha_mode'      => 'v2',
	'wordyeah_widget_url' => 'https://captcha.example.org/v1/public/widget.js',
) );
assert_true( true === $save_eng2['ok'] && 'v2' === $plugin->options->get( 'recaptcha_mode' ), 'A6.5 Save engines persists recaptcha_mode=v2' );
assert_true( true === $plugin->options->get( 'keep_data_on_uninstall' ) && false === $plugin->options->get( 'cf7_auto_inject' ) && 'altcha-sha256-v1' === $plugin->options->get( 'wordyeah_provider' ), 'A6.6 Save engines preserves keep_data_on_uninstall, cf7_auto_inject, and wordyeah_provider' );

// 7. Save forms handler.
$save_forms = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_save_forms',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_save_forms' ),
	'forms'            => array( 'login' => '1', 'woocommerce' => '1', 'cf7' => '1', 'comment' => '0' ),
) );
assert_true( true === $save_forms['ok'], 'A7.1 Save forms succeeds' );
assert_true( array( 'login', 'woocommerce', 'cf7' ) === $plugin->options->get( 'enabled_forms' ), 'A7.2 Saved enabled_forms matches submitted toggles' );

// 8. Node probe handler dynamically probes active primary + fallback endpoints (P1-WPC-05).
// 8a. WordYeah primary probes primary + backup /healthz endpoints.
$plugin->options->update( array(
	'primary_engine'                    => 'wordyeah',
	'fallback_engine'                   => 'wordyeah',
	'wordyeah_verify_endpoint'          => 'https://captcha.wenpai.net/v1/siteverify',
	'wordyeah_fallback_verify_endpoint' => 'https://captcha.wuyan.org/v1/siteverify',
) );
$GLOBALS['wp_mock_http_log'] = array();
$probe_res = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
assert_true( true === $probe_res['ok'] && true === $probe_res['probe']['all_ok'], 'A8.1 Node probe succeeds against WordYeah dual healthz endpoints' );
assert_true( 2 === count( $GLOBALS['wp_mock_http_log'] ), 'A8.2 Probe queried both WordYeah primary and secondary endpoints' );
assert_true( 3 === $GLOBALS['wp_mock_http_log'][0]['args']['timeout'], 'A8.3 Probe enforces 3s timeout' );
$html_tools = render_tab( $admin, 'tools' );
assert_true( false !== strpos( $html_tools, 'HTTP 200' ), 'A8.4 Tools tab displays probed HTTP 200 latency result' );
assert_true( false === strpos( $html_tools, 'wenpai-grid-2' ), 'A8.4b Tools tab uses single-column .wenpai-stack layout (zero .wenpai-grid-2)' );

// P1-7: Probe uses configured custom endpoints (not hardcoded) and marks HTTP 404/405 as unhealthy.
$plugin->options->update( array(
	'wordyeah_verify_endpoint'          => 'https://custom-primary.example.net/v1/siteverify',
	'wordyeah_fallback_verify_endpoint' => 'https://custom-backup.example.org/v1/siteverify',
) );
$GLOBALS['wp_mock_http_log'] = array();
$GLOBALS['wp_mock_http_fn']  = function () {
	return array( 'response' => array( 'code' => 404 ), 'body' => 'Not Found' );
};
$probe_404 = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
assert_true( 'https://custom-primary.example.net/healthz' === $GLOBALS['wp_mock_http_log'][0]['url'], 'A8.5 Probe targets configured primary node /healthz dynamically' );
assert_true( 'https://custom-backup.example.org/healthz' === $GLOBALS['wp_mock_http_log'][1]['url'], 'A8.6 Probe targets configured backup node /healthz dynamically' );
assert_true( false === $probe_404['probe']['all_ok'] && 'bad' === $probe_404['probe']['nodes'][0]['state'], 'A8.7 Probe marks HTTP 404 as unhealthy (not ok)' );

// P1-WPC-05: External primary engine (Turnstile / reCAPTCHA) probed dynamically + invalid secret detection.
$plugin->options->update( array(
	'primary_engine'       => 'turnstile',
	'fallback_engine'      => 'none',
	'turnstile_site_key'   => 'ts_probe_site',
	'turnstile_secret_key' => 'ts_probe_secret',
) );
$GLOBALS['wp_mock_http_log'] = array();
$GLOBALS['wp_mock_http_fn']  = function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => false, 'error-codes' => array( 'invalid-input-secret' ) ) ) );
};
$probe_ts_bad = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
assert_true( 1 === count( $GLOBALS['wp_mock_http_log'] ) && WPCaptcha_Engine_Turnstile::VERIFY_URL === $GLOBALS['wp_mock_http_log'][0]['url'], 'A8.8 Turnstile primary + fallback=none probes only Turnstile siteverify' );
assert_true( false === $probe_ts_bad['probe']['all_ok'] && '密钥无效' === $probe_ts_bad['probe']['nodes'][0]['state_label'], 'A8.9 Probe flags invalid-input-secret from Turnstile siteverify' );

$plugin->options->update( array(
	'primary_engine'          => 'recaptcha',
	'fallback_engine'         => 'wordyeah',
	'recaptcha_site_key'      => 'rc_probe_site',
	'recaptcha_secret_key'    => 'rc_probe_secret',
	'recaptcha_use_cn_mirror' => true,
) );
$GLOBALS['wp_mock_http_log'] = array();
$GLOBALS['wp_mock_http_fn']  = null;
$probe_rc_fb = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
assert_true( 3 === count( $GLOBALS['wp_mock_http_log'] ) && WPCaptcha_Engine_Recaptcha::CN_VERIFY_URL === $GLOBALS['wp_mock_http_log'][0]['url'], 'A8.10 reCAPTCHA + WordYeah fallback probes recaptcha.net + dual WordYeah nodes' );
$GLOBALS['wp_mock_http_fn'] = null;

// 9. Circuit breaker reset handler.
$reset_cb = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_reset_circuit',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_reset_circuit' ),
) );
assert_true( true === $reset_cb['ok'], 'A9.1 Circuit reset handler succeeds' );
assert_true( false === $plugin->engine_manager->is_circuit_open( 'wordyeah' ), 'A9.2 WordYeah circuit is closed after reset' );

// 10. Sanitized JSON export (zero raw secrets) & reset defaults.
$export = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_export_settings',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_export_settings' ),
) );
assert_true( true === $export['ok'] && is_string( $export['json'] ), 'A10.1 Export settings returns JSON string' );
assert_true( false === strpos( $export['json'], $raw_wy_secret ), 'A10.2 Export JSON never contains raw WordYeah secret' );
assert_true( false === strpos( $export['json'], 'TS_NEW_SECRET_123456' ), 'A10.3 Export JSON never contains raw Turnstile secret' );
assert_true( false === strpos( $export['json'], $raw_rc_secret ), 'A10.4 Export JSON never contains raw reCAPTCHA secret' );

$reset_all = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_reset_settings',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_reset_settings' ),
) );
assert_true( true === $reset_all['ok'], 'A10.5 Reset settings succeeds' );
assert_true( 'wordyeah' === $plugin->options->get( 'primary_engine' ), 'A10.6 Reset restores default primary_engine=wordyeah' );
assert_true( '' === $plugin->options->get( 'wordyeah_secret_key' ), 'A10.7 Reset clears stored secrets' );

// 11. L0 Contract 1: Wenpai_Admin_Menu standalone & WPCY nested hook suffix asset enqueuing.
Wenpai_Admin_Menu::reset_for_tests();
add_filter(
	'wenpai_admin_ui_suite_parent_slug',
	function ( $parent, $slug ) {
		return 'wpcaptcha' === $slug ? 'wpcy' : $parent;
	},
	10,
	2
);
$nested_hook = $admin->register_menu();
assert_true( 'wpcy_page_wpcaptcha' === $nested_hook, 'A11.1 Menu registers under WPCY parent when suite grouping filter is active' );
assert_true( false !== strpos( $admin->get_tab_url( 'help' ), 'admin.php?page=wpcaptcha&tab=help' ), 'A11.2 Nested tab URL resolves to admin.php?page=wpcaptcha' );

$GLOBALS['wp_mock_styles']  = array();
$GLOBALS['wp_mock_scripts'] = array();
unset( $_GET['page'] );
$admin->enqueue_assets( 'edit.php' );
assert_true( empty( $GLOBALS['wp_mock_styles']['wenpai-admin-ui']['enqueued'] ), 'A11.3 Does not enqueue kit assets on unrelated admin screens' );

$admin->enqueue_assets( 'wenpai_page_wpcaptcha' );
assert_true( ! empty( $GLOBALS['wp_mock_styles']['wenpai-admin-ui']['enqueued'] ), 'A11.4 Enqueues kit CSS for generic <parent>_page_wpcaptcha hook suffix' );
assert_true( ! empty( $GLOBALS['wp_mock_scripts']['wenpai-admin-ui']['enqueued'] ), 'A11.5 Enqueues kit JS for generic <parent>_page_wpcaptcha hook suffix' );

$GLOBALS['wp_mock_styles']  = array();
$GLOBALS['wp_mock_scripts'] = array();
$admin->enqueue_assets( 'toplevel_page_wpcaptcha' );
assert_true( ! empty( $GLOBALS['wp_mock_styles']['wenpai-admin-ui']['enqueued'] ), 'A11.6 Enqueues kit CSS for toplevel_page_wpcaptcha hook suffix' );

remove_all_filters( 'wenpai_admin_ui_suite_parent_slug' );
Wenpai_Admin_Menu::reset_for_tests();
$standalone_hook = $admin->register_menu();
assert_true( 'settings_page_wpcaptcha' === $standalone_hook, 'A11.7 Restores standalone settings_page_wpcaptcha when suite grouping is inactive' );

// 12. L0 Contract 2: wenpai_plugin_display white-label brand, docs/help URLs, subtitle.
update_option( WPCaptcha_Ecosystem::SITE_BINDING_OPTION, array() );
$default_display = $plugin->ecosystem->get_display();
assert_true( '文派验证' === $default_display['brand'] && '文派验证' === $default_display['name'], 'A12.1 Default display brand/name is 文派验证' );
assert_true( false === $default_display['whitelabel'] && false === $default_display['hide_links'], 'A12.2 Default display has whitelabel=false' );
assert_true( '' !== $default_display['docs_url'] && '' !== $default_display['subtitle'], 'A12.3 Default display exposes docs_url and subtitle' );

add_filter(
	'wenpai_plugin_display',
	function ( $display, $slug ) {
		if ( 'wpcaptcha' !== $slug ) {
			return $display;
		}
		$display['brand']      = '盾牌验证';
		$display['subtitle']   = '企业定制表单防护';
		$display['docs_url']   = 'https://agency.example.net/captcha-docs';
		$display['whitelabel'] = true;
		$display['hide_links'] = true;
		return $display;
	},
	10,
	2
);
$wl_display = $plugin->ecosystem->get_display();
assert_true( '盾牌验证' === $wl_display['brand'] && '盾牌验证' === $wl_display['name'], 'A12.4 wenpai_plugin_display overrides brand and name' );
assert_true( '企业定制表单防护' === $wl_display['subtitle'], 'A12.5 wenpai_plugin_display overrides subtitle' );
assert_true( 'https://agency.example.net/captcha-docs' === $wl_display['docs_url'], 'A12.6 wenpai_plugin_display preserves custom agency docs_url under white-label' );
assert_true( '' === $wl_display['feedback_url'] && '' === $wl_display['homepage_url'], 'A12.7 White-label hides official WenPai feedback and homepage URLs' );
assert_true( true === $plugin->ecosystem->is_white_labeled(), 'A12.8 is_white_labeled() honors wenpai_plugin_display filter' );

$html_wl_help = render_tab( $admin, 'help' );
assert_true( false !== strpos( $html_wl_help, '盾牌验证' ), 'A12.9 White-label brand renders in admin shell' );
assert_true( false === strpos( $html_wl_help, 'meta.cyberforums.com' ), 'A12.10 White-label Help tab hides official feedback link' );
assert_true( false === strpos( $html_wl_help, 'https://wpcy.com/captcha' ), 'A12.11 White-label Help tab hides official homepage link' );
remove_all_filters( 'wenpai_plugin_display' );

// 13. L0 Contract 3: wenpai_site_diagnostics & zero secret/site key leakage.
$diag_wy_site   = 'wy_pk_DIAG_SECRET_GUARD_111';
$diag_wy_secret = 'wy_sk_DIAG_SECRET_GUARD_222';
$diag_ts_site   = 'ts_pk_DIAG_SECRET_GUARD_333';
$diag_ts_secret = 'ts_sk_DIAG_SECRET_GUARD_444';
$diag_rc_site   = 'rc_pk_DIAG_SECRET_GUARD_555';
$diag_rc_secret = 'rc_sk_DIAG_SECRET_GUARD_666';

$plugin->options->update( array(
	'primary_engine'       => 'wordyeah',
	'fallback_engine'      => 'wordyeah',
	'wordyeah_site_key'    => $diag_wy_site,
	'wordyeah_secret_key'  => $diag_wy_secret,
	'turnstile_site_key'   => $diag_ts_site,
	'turnstile_secret_key' => $diag_ts_secret,
	'recaptcha_site_key'   => $diag_rc_site,
	'recaptcha_secret_key' => $diag_rc_secret,
	'fail_open_l1'         => true,
	'enabled_forms'        => array( 'login', 'register', 'comment' ),
) );
$plugin->engine_manager->reset_circuit();

$diag_entries = apply_filters( 'wenpai_site_diagnostics', array() );
assert_true( isset( $diag_entries['wpcaptcha'] ) && is_array( $diag_entries['wpcaptcha'] ), 'A13.1 wenpai_site_diagnostics returns entry keyed by wpcaptcha' );
$diag_entry = $diag_entries['wpcaptcha'];
assert_true( 'wpcaptcha' === $diag_entry['slug'], 'A13.2 Diagnostics entry includes slug=wpcaptcha' );
assert_true( ! empty( $diag_entry['name'] ) && ! empty( $diag_entry['version'] ), 'A13.3 Diagnostics entry includes name and version' );
assert_true( 'active' === $diag_entry['status'] && ! empty( $diag_entry['summary'] ), 'A13.4 Diagnostics entry includes status=active and summary' );
assert_true( ! empty( $diag_entry['items'] ) && count( $diag_entry['items'] ) >= 4, 'A13.5 Diagnostics entry includes structured items (provider, forms, failover, WP/PHP)' );

$diag_json = json_encode( $diag_entry, JSON_UNESCAPED_UNICODE );
assert_true( false !== strpos( $diag_json, '无言验证' ), 'A13.6 Diagnostics items include active captcha provider' );
assert_true( false !== strpos( $diag_json, '登录' ) && false !== strpos( $diag_json, '注册' ) && false !== strpos( $diag_json, '评论' ), 'A13.7 Diagnostics items include protected surfaces (login/register/comment)' );
assert_true( false !== strpos( $diag_json, '应急放行' ) && false !== strpos( $diag_json, 'PHP' ), 'A13.8 Diagnostics items include fail-open state and PHP version' );

foreach ( array( $diag_wy_site, $diag_wy_secret, $diag_ts_site, $diag_ts_secret, $diag_rc_site, $diag_rc_secret ) as $kidx => $sensitive ) {
	$n = $kidx + 1;
	assert_true( false === strpos( $diag_json, $sensitive ), "A13.9.{$n} wenpai_site_diagnostics never exposes site/secret key #{$n}" );
}

$kit_collected = Wenpai_Admin_UI::site_diagnostics_collect();
assert_true( 1 === count( $kit_collected ) && 'wpcaptcha' === $kit_collected[0]['slug'], 'A13.10 Wenpai_Admin_UI::site_diagnostics_collect() normalizes wpcaptcha entry cleanly' );

$legacy_diag = apply_filters( 'wenpai_admin_ui_site_diagnostics', array() );
assert_true( isset( $legacy_diag['wpcaptcha'] ), 'A13.11 wenpai_admin_ui_site_diagnostics mirror filter also returns wpcaptcha entry' );

// 14. L0 Contract 4: wpcy_service_status across active, degraded, and unconfigured states.
$svc_active = apply_filters( 'wpcy_service_status', array(), array() );
assert_true( isset( $svc_active['wpcaptcha'] ) && is_array( $svc_active['wpcaptcha'] ), 'A14.1 wpcy_service_status returns entry keyed by wpcaptcha' );
assert_true( true === $svc_active['wpcaptcha']['configured'] && true === $svc_active['wpcaptcha']['active'], 'A14.2 Configured healthy plugin reports configured=true, active=true' );
assert_true( 'ok' === $svc_active['wpcaptcha']['state'] && ! empty( $svc_active['wpcaptcha']['summary'] ), 'A14.3 Active service status returns state=ok and summary' );
assert_true( false !== strpos( $svc_active['wpcaptcha']['settings_url'], 'page=wpcaptcha' ) && $svc_active['wpcaptcha']['action_url'] === $svc_active['wpcaptcha']['settings_url'], 'A14.4 Service status returns valid settings_url and action_url' );

$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'upstream_timeout' );
$svc_degraded = apply_filters( 'wpcy_service_status', array(), array() );
assert_true( true === $svc_degraded['wpcaptcha']['configured'] && false === $svc_degraded['wpcaptcha']['active'], 'A14.5 Open circuit reports configured=true, active=false' );
assert_true( 'warn' === $svc_degraded['wpcaptcha']['state'] && 'degraded' === $svc_degraded['wpcaptcha']['status'], 'A14.6 Open circuit reports state=warn, status=degraded' );
$plugin->engine_manager->reset_circuit();

$plugin->options->update( array( 'wordyeah_site_key' => '', 'wordyeah_secret_key' => '' ) );
$svc_unconf = apply_filters( 'wpcy_service_status', array(), array() );
assert_true( false === $svc_unconf['wpcaptcha']['configured'] && false === $svc_unconf['wpcaptcha']['active'], 'A14.7 Unconfigured plugin reports configured=false, active=false' );
assert_true( 'warn' === $svc_unconf['wpcaptcha']['state'] && false !== strpos( $svc_unconf['wpcaptcha']['settings_url'], 'tab=engines' ), 'A14.8 Unconfigured service status points to engines tab' );

// 15. Help tab: kit help_page(), scoped affiliated_plugins (wp-china-yes + wpcomments only), zero key leaks.
$plugin->options->update( array(
	'wordyeah_site_key'   => $diag_wy_site,
	'wordyeah_secret_key' => $diag_wy_secret,
) );
$html_help = render_tab( $admin, 'help' );
assert_true( false !== strpos( $html_help, '使用指南与常见问题' ), 'A15.1 Help tab renders kit help_page() FAQ card' );
assert_true( false !== strpos( $html_help, '文派叶子' ), 'A15.2 Help tab affiliated_plugins includes wp-china-yes' );
assert_true( false !== strpos( $html_help, '文派品注' ), 'A15.3 Help tab affiliated_plugins includes wpcomments' );
assert_true( false === strpos( $html_help, '文派别名' ) && false === strpos( $html_help, '笔笙编辑器' ), 'A15.4 Help tab affiliated_plugins excludes unrelated WenPai plugins' );
assert_true( false === strpos( $html_help, $diag_wy_site ) && false === strpos( $html_help, $diag_wy_secret ), 'A15.5 Help tab diagnostics never exposes site key or secret key' );
assert_true( false === strpos( $html_help, 'class="wenpai-help__step">' ), 'A15.6 Help tab renders clean dotless disclosure steps with zero legacy numbered blue circles' );

$html_engines = render_tab( $admin, 'engines' );
assert_true( false !== strpos( $html_engines, 'class="field' ) && false !== strpos( $html_engines, 'field-ctl' ) && false !== strpos( $html_engines, 'data-wenpai-depends-on="primary_engine"' ), 'A15.7 Engines tab uses canonical kit .field/.field-ctl rows and data-wenpai-depends-on' );

$html_tools_ui = render_tab( $admin, 'tools' );
assert_true( false !== strpos( $html_tools_ui, 'wenpai-tool-card--reset' ) && false === strpos( $html_tools_ui, 'card-foot start"><button type="submit" class="btn btn-danger"' ), 'A15.8 Tools tab renders circuit reset card with standard kit danger confirm-gate layout' );
assert_true( false !== strpos( $html_tools_ui, 'wpcaptcha_reset_settings_gate' ), 'A15.9 Tools Reset requires confirmation gate()' );

// 16. Overview S2 unlock_gate + dead switch wpcy_passport_auto_issue removal (P0-WPC-03) + white-label WordYeah link.
remove_all_filters( 'wenpai_is_wp-china-yes_active' );
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
remove_all_filters( 'wenpai_plugin_display' );
update_option( WPCaptcha_Ecosystem::SITE_BINDING_OPTION, array() );

// 16.1 Locked state: Overview renders locked native wp-china-yes unlock_gate; Engines has NO dead switch and shows calm WordYeah key link.
add_filter( 'wenpai_is_wp_china_yes_active', function () { return false; } );
$html_ov_locked  = render_tab( $admin, 'overview' );
$html_eng_locked = render_tab( $admin, 'engines' );
assert_true(
	false !== strpos( $html_ov_locked, 'data-wenpai-unlock-gate="wp-china-yes"' ) && false !== strpos( $html_ov_locked, 'data-wenpai-unlock-state="locked"' ),
	'A16.1 Overview renders locked native wp-china-yes unlock_gate when inactive'
);
assert_true(
	false === strpos( $html_eng_locked, 'wpcy_passport_auto_issue' ),
	'A16.2 Dead switch wpcy_passport_auto_issue is completely removed from Engines tab'
);
assert_true(
	false !== strpos( $html_eng_locked, '获取无言站点密钥 ↗' ) && false !== strpos( $html_eng_locked, 'placeholder="wy_site_..."' ),
	'A16.3 Engines tab shows calm 获取无言站点密钥 ↗ link and wy_site_... placeholder'
);
assert_true(
	false !== strpos( $html_eng_locked, '无言站点公钥' ) && false !== strpos( $html_eng_locked, '无言服务端密钥' ) && false === strpos( $html_eng_locked, 'Sitekey' ),
	'A16.3b Engines tab uses pure Chinese labels (站点公钥 / 服务端密钥)'
);

// 16.2 Legacy DB key wpcy_passport_auto_issue is cleanly ignored on save & sanitize.
$legacy_save = $admin->handle_post_actions( array(
	'wpcaptcha_action'         => 'wpcaptcha_save_engines',
	'_wpnonce'                 => wp_create_nonce( 'wpcaptcha_save_engines' ),
	'primary_engine'           => 'wordyeah',
	'wordyeah_site_key'        => 'wy_free_key_preserved',
	'wpcy_passport_auto_issue' => '1',
) );
assert_true( true === $legacy_save['ok'], 'A16.4 Manual engine save succeeds when legacy wpcy_passport_auto_issue is passed' );
assert_true( 'wy_free_key_preserved' === $plugin->options->get( 'wordyeah_site_key' ), 'A16.5 Manual WordYeah key remains free and writable' );
assert_true( null === $plugin->options->get( 'wpcy_passport_auto_issue', null ), 'A16.6 Legacy wpcy_passport_auto_issue is cleanly ignored and not persisted' );

// Swapped secret key pasted into sitekey is rejected without overwriting valid sitekey.
$swap_save = $admin->handle_post_actions( array(
	'wpcaptcha_action'  => 'wpcaptcha_save_engines',
	'_wpnonce'          => wp_create_nonce( 'wpcaptcha_save_engines' ),
	'primary_engine'    => 'wordyeah',
	'wordyeah_site_key' => 'wy_sk_mistaken_secret',
) );
assert_true( 'warn' === $swap_save['level'] && 'wy_free_key_preserved' === $plugin->options->get( 'wordyeah_site_key' ), 'A16.7 Pasting wy_sk_* into sitekey warns and preserves previous sitekey' );

// 16.3 Unlocked state: Overview unlock_gate switches to unlocked + 已联动 when wp-china-yes is active.
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
add_filter( 'wenpai_is_wp_china_yes_active', function () { return true; } );
$html_ov_unlocked = render_tab( $admin, 'overview' );
assert_true(
	false !== strpos( $html_ov_unlocked, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $html_ov_unlocked, '已联动' ),
	'A16.8 Overview unlock_gate switches to unlocked + 已联动 when wp-china-yes is active'
);

// 16.4 White-label hides official wpcy.com / wenpai.org / wordyeah.com links across Overview and Engines.
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
add_filter( 'wenpai_is_wp_china_yes_active', function () { return false; } );
add_filter(
	'wenpai_plugin_display',
	function ( $display, $slug ) {
		if ( 'wpcaptcha' === $slug ) {
			$display['whitelabel'] = true;
			$display['hide_links'] = true;
		}
		return $display;
	},
	10,
	2
);
$html_wl_ov  = render_tab( $admin, 'overview' );
$html_wl_eng = render_tab( $admin, 'engines' );
assert_true(
	false === strpos( $html_wl_ov, 'wpcy.com' ) && false === strpos( $html_wl_ov, 'wenpai.org' ),
	'A16.12 White-label Overview unlock_gate hides wpcy.com and wenpai.org links'
);
assert_true(
	false === strpos( $html_wl_eng, 'wpcy.com' ) && false === strpos( $html_wl_eng, 'wenpai.org' ) && false === strpos( $html_wl_eng, 'wordyeah.com' ) && false === strpos( $html_wl_eng, '获取无言站点密钥' ),
	'A16.13 White-label Engines hides official wpcy.com, wenpai.org, and wordyeah.com key links'
);
remove_all_filters( 'wenpai_is_wp_china_yes_active' );
remove_all_filters( 'wenpai_plugin_display' );

// 17. Security hygiene: ZERO internal slugs/domains/cURL errors in visible text across ALL tabs.
$extract_visible_text = static function ( $html ) {
	$clean = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
	return html_entity_decode( strip_tags( (string) $clean ), ENT_QUOTES, 'UTF-8' );
};

// Simulate sibling active + site binding + open circuit with raw cURL error + tools probe cURL error.
update_option( 'active_plugins', array( 'wordyeah-captcha/wordyeah-captcha.php' ) );
update_option( WPCaptcha_Ecosystem::SITE_BINDING_OPTION, array( 'site_id' => 'wpcy_internal_99', 'bound' => true, 'white_label' => false ) );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'cURL error 28: Connection timed out after 3000 milliseconds' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'cURL error 28: Connection timed out after 3000 milliseconds' );
$plugin->engine_manager->record_engine_failure( 'wordyeah', 'cURL error 28: Connection timed out after 3000 milliseconds' );

$GLOBALS['wp_mock_http_fn'] = function () {
	return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out after 3000 milliseconds' );
};
$probe_err = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
$GLOBALS['wp_mock_http_fn'] = null;
assert_true(
	false === stripos( (string) $probe_err['probe']['nodes'][0]['detail'], 'cURL error' )
	&& false !== strpos( (string) $probe_err['probe']['nodes'][0]['detail'], '连接超时' ),
	'A17.1 Node probe sanitizes raw cURL error 28 into human Chinese'
);

$forbidden_visible = array(
	'license.wenpai.net',
	'wp-china-yes',
	'wordyeah-captcha',
	'wenpai_site_binding',
	'wpcy_internal_99',
	'文派验证码',
	'引擎',
	'cURL error',
	'api.wenpai.net',
);

foreach ( array( 'overview', 'engines', 'forms', 'tools', 'help' ) as $tab_id ) {
	$visible = $extract_visible_text( render_tab( $admin, $tab_id ) );
	foreach ( $forbidden_visible as $needle ) {
		assert_true(
			false === stripos( $visible, $needle ),
			"A17.2.{$tab_id} visible text contains zero '{$needle}'"
		);
	}
	if ( 'help' !== $tab_id ) {
		assert_true(
			false === stripos( $visible, 'updates.wenpai.net' ),
			"A17.3.{$tab_id} visible text contains zero 'updates.wenpai.net'"
		);
	}
}

// Verify normal state (no sibling, free tier) omits redundant debug rows from ecosystem card.
update_option( 'active_plugins', array() );
WPCaptcha_CLI::reset_circuit_breakers();
$ov_clean = $extract_visible_text( render_tab( $admin, 'overview' ) );
assert_true(
	false === strpos( $ov_clean, '同源验证插件检测' ) && false === strpos( $ov_clean, '商业授权状态' ),
	'A17.4 Normal free state omits redundant sibling & license debug rows from Overview ecosystem card'
);

// Verify sibling-active state shows honest Chinese yield warning without raw slug.
update_option( 'active_plugins', array( 'wordyeah-captcha/wordyeah-captcha.php' ) );
$ov_sib = $extract_visible_text( render_tab( $admin, 'overview' ) );
assert_true(
	false !== strpos( $ov_sib, '同源验证插件检测' ) && false !== strpos( $ov_sib, '已检测到独立无言验证插件并自动暂停重叠表单挂载，避免双框冲突' ) && false === stripos( $ov_sib, 'wordyeah-captcha' ),
	'A17.5 Sibling active state renders honest yield notice without raw wordyeah-captcha slug'
);
update_option( 'active_plugins', array() );

// Verify secret key rows render inline pill_html via array args inside .wenpai-row--tight (never empty gray pill).
$plugin->options->update( array( 'wordyeah_secret_key' => '' ) );
$eng_unset_html = render_tab( $admin, 'engines' );
assert_true(
	false !== strpos( $eng_unset_html, '<span class="wenpai-row wenpai-row--tight"><span class="wenpai-field__secret">' )
	&& false !== strpos( $eng_unset_html, '<span class="pill mute">未配置</span>' )
	&& false === strpos( $eng_unset_html, '<span class="pill"></span>' ),
	'A18.1 Engines tab renders inline 未配置 pill inside wenpai-row--tight without empty gray pill'
);
$plugin->options->update( array( 'wordyeah_secret_key' => 'wy_sk_pill_check_999' ) );
$eng_set_html = render_tab( $admin, 'engines' );
assert_true(
	false !== strpos( $eng_set_html, '<span class="pill ok">已配置</span>' ),
	'A18.2 Engines tab renders inline 已配置 ok pill when secret key is configured'
);
$plugin->options->update( array( 'wordyeah_secret_key' => '' ) );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
