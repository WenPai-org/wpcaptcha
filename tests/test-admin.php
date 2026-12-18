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
function wp_register_style( $handle, $src, $deps = array(), $ver = false ) { $GLOBALS['wp_mock_styles'][ $handle ] = array( 'src' => $src, 'enqueued' => false ); }
function wp_enqueue_style( $handle ) { $GLOBALS['wp_mock_styles'][ $handle ]['enqueued'] = true; }
function wp_register_script( $handle, $src, $deps = array(), $ver = false, $in_footer = false ) { $GLOBALS['wp_mock_scripts'][ $handle ] = array( 'src' => $src, 'enqueued' => false ); }
function wp_enqueue_script( $handle ) { $GLOBALS['wp_mock_scripts'][ $handle ]['enqueued'] = true; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['wp_mock_actions'][ $tag ][] = $cb; }
function add_filter( $tag, $cb, $prio = 10 ) { $GLOBALS['wp_mock_filters'][ $tag ][] = $cb; }
function has_filter( $tag, $cb = false ) { return ! empty( $GLOBALS['wp_mock_filters'][ $tag ] ); }
function do_action( $tag ) {}
function apply_filters( $tag, $value ) { return $value; }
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
assert_true( false !== strpos( $html_empty, 'class="wenpai-app"' ), 'A2.1 Overview renders .wenpai-app shell' );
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

foreach ( array( 'overview', 'engines', 'forms', 'tools' ) as $tab_id ) {
	$html = render_tab( $admin, $tab_id );
	assert_true( false !== strpos( $html, 'class="wenpai-app"' ), "A3.{$tab_id}.1 Tab {$tab_id} renders .wenpai-app" );
	assert_true( false === strpos( $html, $raw_wy_secret ), "A3.{$tab_id}.2 Tab {$tab_id} leaks zero raw WordYeah secret" );
	assert_true( false === strpos( $html, $raw_ts_secret ), "A3.{$tab_id}.3 Tab {$tab_id} leaks zero raw Turnstile secret" );
	assert_true( false === strpos( $html, $raw_rc_secret ), "A3.{$tab_id}.4 Tab {$tab_id} leaks zero raw reCAPTCHA secret" );
	assert_true( false === strpos( $html, 'style=' ), "A3.{$tab_id}.5 Tab {$tab_id} has zero inline style= attributes" );
	assert_true( false === strpos( $html, 'form-table' ), "A3.{$tab_id}.6 Tab {$tab_id} has zero .form-table" );
	assert_true( false === strpos( $html, '—' ), "A3.{$tab_id}.7 Tab {$tab_id} has zero em-dashes" );
}

$html_normal = render_tab( $admin, 'overview' );
assert_true( false !== strpos( $html_normal, '321' ), 'A3.8 Overview renders real 7-day verified metric (321)' );
assert_true( false !== strpos( $html_normal, 'wpcy_site_8899' ), 'A3.9 Overview displays wp-china-yes site binding' );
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

// 8. Node probe handler stores transient and renders HTTP code + latency in tools tab.
$GLOBALS['wp_mock_http_log'] = array();
$probe_res = $admin->handle_post_actions( array(
	'wpcaptcha_action' => 'wpcaptcha_probe_nodes',
	'_wpnonce'         => wp_create_nonce( 'wpcaptcha_probe_nodes' ),
) );
assert_true( true === $probe_res['ok'] && true === $probe_res['probe']['all_ok'], 'A8.1 Node probe succeeds against dual healthz endpoints' );
assert_true( 2 === count( $GLOBALS['wp_mock_http_log'] ), 'A8.2 Probe queried both primary and secondary endpoints' );
assert_true( 3 === $GLOBALS['wp_mock_http_log'][0]['args']['timeout'], 'A8.3 Probe enforces 3s timeout' );
$html_tools = render_tab( $admin, 'tools' );
assert_true( false !== strpos( $html_tools, 'HTTP 200' ), 'A8.4 Tools tab displays probed HTTP 200 latency result' );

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

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
