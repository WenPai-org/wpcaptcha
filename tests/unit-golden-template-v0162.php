<?php
/**
 * Offline unit test suite for WPCaptcha Golden Template rollout (Wave S3-B Lane 2):
 * - Multisite M1 (MultisiteOptionStore, lock tamper guard, hide-subsite-menu, wp_delete_site cleanup)
 * - SuiteRegistrar + D-54 Opt-In Telemetry (UsageBeacon default OFF, zero secrets/PII, white-label suppression)
 * - Standard Demo-Data Fixture Pack (DEMO-STD-2026-21: empty/demo/error/multisite, prod guard, idempotent backup, zero-residue reset)
 * - Declarative .tushuo/wpcaptcha.json (real DOM selectors + credential masks) & <=500L/320L line budgets.
 *
 * @package WPCaptcha
 */

$php_issues = array();
set_error_handler( static function ( $errno, $errstr, $errfile, $errline ) use ( &$php_issues ) {
	$php_issues[] = sprintf( '[%d] %s (%s:%d)', $errno, $errstr, basename( $errfile ), $errline );
	return true;
} );

$root     = dirname( __DIR__ );
$tmp_base = sys_get_temp_dir() . '/wpcaptcha-golden-tests-' . getmypid();
$content  = $tmp_base . '/wp-content';
if ( ! is_dir( $content ) ) {
	mkdir( $content, 0777, true );
}

define( 'ABSPATH', $tmp_base . '/' );
define( 'WP_CONTENT_DIR', $content );
define( 'WP_PLUGIN_DIR', dirname( $root ) );
define( 'WPCAPTCHA_TESTING', true );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'DAY_IN_SECONDS', 86400 );

if ( ! class_exists( 'WP_Error', false ) ) {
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
}

$GLOBALS['wpc_gt'] = array(
	'blog_options'  => array( 1 => array(), 2 => array() ),
	'site_options'  => array(),
	'transients'    => array(),
	'filters'       => array(),
	'actions'       => array(),
	'crons'         => array(),
	'options_pages' => array(),
	'submenus'      => array(),
	'is_multisite'  => false,
	'is_network'    => false,
	'current_blog'  => 1,
	'blog_stack'    => array(),
	'env_type'      => 'local',
	'caps'          => array(
		'manage_options'         => true,
		'manage_network_options' => true,
	),
	'sites'         => array(
		1 => (object) array( 'blog_id' => 1, 'domain' => 'main.invalid', 'path' => '/' ),
		2 => (object) array( 'blog_id' => 2, 'domain' => 'sub.invalid', 'path' => '/' ),
	),
);

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function is_admin() { return true; }
function wp_get_environment_type() { return (string) $GLOBALS['wpc_gt']['env_type']; }
function is_multisite() { return (bool) $GLOBALS['wpc_gt']['is_multisite']; }
function is_network_admin() { return (bool) $GLOBALS['wpc_gt']['is_network']; }
function get_current_blog_id() { return (int) $GLOBALS['wpc_gt']['current_blog']; }
function get_current_user_id() { return 1; }
function get_site( $blog_id ) { return $GLOBALS['wpc_gt']['sites'][ (int) $blog_id ] ?? null; }
function get_sites( $args = array() ) { unset( $args ); return array_values( $GLOBALS['wpc_gt']['sites'] ); }
function switch_to_blog( $blog_id ) {
	$GLOBALS['wpc_gt']['blog_stack'][] = $GLOBALS['wpc_gt']['current_blog'];
	$GLOBALS['wpc_gt']['current_blog'] = (int) $blog_id;
	if ( ! isset( $GLOBALS['wpc_gt']['blog_options'][ (int) $blog_id ] ) ) {
		$GLOBALS['wpc_gt']['blog_options'][ (int) $blog_id ] = array();
	}
	return true;
}
function restore_current_blog() {
	$prev = array_pop( $GLOBALS['wpc_gt']['blog_stack'] );
	if ( null !== $prev ) {
		$GLOBALS['wpc_gt']['current_blog'] = (int) $prev;
	}
	return true;
}
function get_option( $name, $default = false ) {
	$bid = get_current_blog_id();
	return array_key_exists( $name, $GLOBALS['wpc_gt']['blog_options'][ $bid ] )
		? $GLOBALS['wpc_gt']['blog_options'][ $bid ][ $name ]
		: $default;
}
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$bid   = get_current_blog_id();
	$old   = $GLOBALS['wpc_gt']['blog_options'][ $bid ][ $name ] ?? false;
	$value = apply_filters( 'pre_update_option_' . $name, $value, $old, $name );
	$GLOBALS['wpc_gt']['blog_options'][ $bid ][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	$bid = get_current_blog_id();
	unset( $GLOBALS['wpc_gt']['blog_options'][ $bid ][ $name ] );
	return true;
}
function delete_blog_option( $blog_id, $name ) {
	unset( $GLOBALS['wpc_gt']['blog_options'][ (int) $blog_id ][ $name ] );
	return true;
}
function get_site_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpc_gt']['site_options'] )
		? $GLOBALS['wpc_gt']['site_options'][ $name ]
		: $default;
}
function update_site_option( $name, $value ) {
	$GLOBALS['wpc_gt']['site_options'][ $name ] = $value;
	return true;
}
function delete_site_option( $name ) {
	unset( $GLOBALS['wpc_gt']['site_options'][ $name ] );
	return true;
}
function get_transient( $k ) { return $GLOBALS['wpc_gt']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { unset( $ttl ); $GLOBALS['wpc_gt']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['wpc_gt']['transients'][ $k ] ); return true; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['wpc_gt']['caps'][ $cap ] ); }
function is_super_admin() { return ! empty( $GLOBALS['wpc_gt']['caps']['manage_network_options'] ); }
function add_filter( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpc_gt']['filters'][ $tag ][ $priority ][] = array( $cb, $accepted_args );
	return true;
}
function remove_filter( $tag, $cb, $priority = 10 ) {
	if ( empty( $GLOBALS['wpc_gt']['filters'][ $tag ][ $priority ] ) ) {
		return false;
	}
	foreach ( $GLOBALS['wpc_gt']['filters'][ $tag ][ $priority ] as $i => $item ) {
		if ( $item[0] === $cb ) {
			unset( $GLOBALS['wpc_gt']['filters'][ $tag ][ $priority ][ $i ] );
		}
	}
	return true;
}
function apply_filters( $tag, $value, ...$args ) {
	if ( empty( $GLOBALS['wpc_gt']['filters'][ $tag ] ) ) {
		return $value;
	}
	$buckets = $GLOBALS['wpc_gt']['filters'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $callbacks ) {
		foreach ( $callbacks as $item ) {
			$call_args = array_merge( array( $value ), $args );
			$value     = call_user_func_array( $item[0], array_slice( $call_args, 0, max( 1, (int) $item[1] ) ) );
		}
	}
	return $value;
}
function add_action( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wpc_gt']['actions'][ $tag ][ $priority ][] = array( $cb, $accepted_args );
	return add_filter( $tag, $cb, $priority, $accepted_args );
}
function do_action( $tag, ...$args ) {
	if ( empty( $GLOBALS['wpc_gt']['actions'][ $tag ] ) ) {
		return;
	}
	$buckets = $GLOBALS['wpc_gt']['actions'][ $tag ];
	ksort( $buckets );
	foreach ( $buckets as $callbacks ) {
		foreach ( $callbacks as $item ) {
			call_user_func_array( $item[0], array_slice( $args, 0, max( 0, (int) $item[1] ) ) );
		}
	}
}
function wp_next_scheduled( $hook ) { return $GLOBALS['wpc_gt']['crons'][ $hook ] ?? false; }
function wp_schedule_event( $ts, $recurrence, $hook ) { $GLOBALS['wpc_gt']['crons'][ $hook ] = compact( 'ts', 'recurrence' ); return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['wpc_gt']['crons'][ $hook ] ); return 1; }
function home_url( $path = '' ) { return 'http://cn-demo.invalid/' . ltrim( (string) $path, '/' ); }
function admin_url( $p = '' ) { return 'http://cn-demo.invalid/wp-admin/' . ltrim( (string) $p, '/' ); }
function network_admin_url( $p = '' ) { return 'http://cn-demo.invalid/wp-admin/network/' . ltrim( (string) $p, '/' ); }
function plugins_url( $p = '', $plugin = '' ) { unset( $plugin ); return 'http://cn-demo.invalid/wp-content/plugins/wpcaptcha/' . ltrim( (string) $p, '/' ); }
function plugin_dir_url( $f ) { unset( $f ); return 'http://cn-demo.invalid/wp-content/plugins/wpcaptcha/'; }
function plugin_basename( $f ) { unset( $f ); return 'wpcaptcha/wpcaptcha.php'; }
function wp_salt( $scheme = 'auth' ) { return 'wpcaptcha-unit-salt-' . $scheme; }
function get_locale() { return 'zh_CN'; }
function get_bloginfo( $show = '' ) { return 'version' === $show ? '6.8' : '示例站点'; }
function __( $text, $domain = null ) { unset( $domain ); return (string) $text; }
function esc_html__( $text, $domain = null ) { unset( $domain ); return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text, $domain = null ) { unset( $domain ); return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return (string) $url; }
function esc_url_raw( $url ) { return (string) $url; }
function sanitize_key( $v ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_html_class( $v ) { return (string) preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $v ); }
function absint( $v ) { return abs( (int) $v ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', (string) $p ); }
function trailingslashit( $p ) { return rtrim( (string) $p, '/\\' ) . '/'; }
function untrailingslashit( $p ) { return rtrim( (string) $p, '/\\' ); }
function wp_unslash( $v ) { return $v; }
function checked( $c, $cur = true, $echo = true ) { $r = (string) $c === (string) $cur ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function selected( $s, $cur = true, $echo = true ) { $r = (string) $s === (string) $cur ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function disabled( $d, $cur = true, $echo = true ) { $r = (string) $d === (string) $cur ? ' disabled="disabled"' : ''; if ( $echo ) { echo $r; } return $r; }
function add_query_arg( $args, $url = '' ) { if ( is_string( $args ) ) { return (string) $url; } $sep = false === strpos( (string) $url, '?' ) ? '?' : '&'; return $url . $sep . http_build_query( $args ); }
function add_options_page( $t, $l, $c, $s, $cb ) { unset( $cb ); $GLOBALS['wpc_gt']['options_pages'][ $s ] = compact( 't', 'l', 'c', 's' ); return 'settings_page_' . $s; }
function add_submenu_page( $p, $t, $l, $c, $s, $cb ) { unset( $cb ); $GLOBALS['wpc_gt']['submenus'][ $s ] = compact( 'p', 't', 'l', 'c', 's' ); return $p . '_page_' . $s; }
function wp_create_nonce( $action = -1 ) { return 'nonce-' . sanitize_key( (string) $action ); }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
	unset( $referer );
	$o = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	if ( $display ) { echo $o; }
	return $o;
}
function check_admin_referer( $action = -1 ) { unset( $action ); return true; }
function wp_safe_redirect( $url ) { $GLOBALS['wpc_gt']['last_redirect'] = $url; return true; }
function wp_json_encode( $data ) { return json_encode( $data ); }
function wp_parse_args( $a, $d = array() ) { return is_array( $a ) ? array_merge( $d, $a ) : $d; }
function wp_kses( $s, $a = array() ) { unset( $a ); return (string) $s; }
function wp_kses_post( $d ) { return (string) $d; }
function wp_kses_allowed_html( $c = '' ) { unset( $c ); return array(); }

require_once $root . '/wpcaptcha.php';
do_action( 'plugins_loaded' );
$plugin = wpcaptcha_boot_plugin();
$admin  = $plugin->admin;

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		return;
	}
	++$failed;
	echo "[FAIL] {$label}\n";
};

// === 1. SuiteRegistrar + D-54 Opt-In Telemetry ===
$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon( 'wpcaptcha' );
$assert( null !== $beacon, 'GT1.1 SuiteRegistrar attaches UsageBeacon for wpcaptcha' );
$assert( false === WPCaptcha_Telemetry::is_opted_in(), 'GT1.2 telemetry_opt_in defaults strictly to false' );
$assert( false === $beacon->can_send(), 'GT1.3 UsageBeacon::can_send() is false when default OFF' );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpcaptcha' ), 'GT1.4 Weekly cron unscheduled when default OFF' );

$diag = apply_filters( 'wenpai_site_diagnostics', array() );
$assert( isset( $diag['wpcaptcha']['multisite']['profile'] ) && 'M1' === $diag['wpcaptcha']['multisite']['profile'], 'GT1.5 Diagnostics includes multisite profile M1' );

WPCaptcha_Telemetry::set_opt_in( true );
$assert( true === WPCaptcha_Telemetry::is_opted_in(), 'GT1.6 set_opt_in(true) persists opt-in' );
$assert( false !== wp_next_scheduled( 'wenpai_core_usage_beacon_wpcaptcha' ), 'GT1.7 Weekly cron scheduled after opt-in' );
$payload_json = (string) json_encode( $beacon->build_payload() );
$assert( false === strpos( $payload_json, 'cn-demo.invalid' ) && false === strpos( $payload_json, 'secret' ), 'GT1.8 UsageBeacon payload leaks zero domain or secrets' );

WPCaptcha_Telemetry::set_opt_in( false );
$assert( false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpcaptcha' ), 'GT1.9 Opting out clears scheduled cron' );

// === 2. Multisite M1 Governance, Tamper Guard, Menu Hide & Cleanup ===
$GLOBALS['wpc_gt']['is_multisite'] = true;
$GLOBALS['wpc_gt']['is_network']   = true;
WPCaptcha_Multisite_Store::save_network_values( array(
	'primary_engine'      => 'wordyeah',
	'wordyeah_site_key'   => 'net_wy_site_key_100',
	'wordyeah_secret_key' => 'net_wy_secret_key_100',
	'fail_open_l1'        => true,
	'enabled_forms'       => array( 'login', 'register', 'comment' ),
), true );
WPCaptcha_Multisite_Store::set_locked_keys( array( 'primary_engine', 'wordyeah_site_key', 'wordyeah_secret_key', 'fail_open_l1' ) );

$GLOBALS['wpc_gt']['is_network']   = false;
$GLOBALS['wpc_gt']['current_blog'] = 2;
$plugin->options->update( array(
	'primary_engine'    => 'turnstile',
	'wordyeah_site_key' => 'tampered_subsite_key',
	'enabled_forms'     => array( 'login' ),
) );
$eff = $plugin->options->get_all();
$assert( 'wordyeah' === $eff['primary_engine'] && 'net_wy_site_key_100' === $eff['wordyeah_site_key'], 'GT2.1 Server-side lock blocks subsite overwrite of locked engine & sitekey' );
$assert( array( 'login' ) === $eff['enabled_forms'], 'GT2.2 Unlocked enabled_forms permits subsite override' );
$assert( 'network_locked' === WPCaptcha_Multisite_UI::field_provenance( 'wordyeah_site_key' ), 'GT2.3 Locked key provenance is network_locked' );
$assert( 'site_override' === WPCaptcha_Multisite_UI::field_provenance( 'enabled_forms' ), 'GT2.4 Overridden key provenance is site_override' );

$GLOBALS['wpc_gt']['is_network'] = true;
$ms_ui = new WPCaptcha_Multisite_UI( $plugin->ecosystem );
ob_start();
$ms_ui->render_network_page();
$net_html = (string) ob_get_clean();
$assert( false !== strpos( $net_html, 'data-wenpai-ms-scope="network"' ), 'GT2.5 Network page renders multisite_scope_banner (network)' );
$assert( false !== strpos( $net_html, 'data-wenpai-ms-hide-menu="1"' ), 'GT2.6 Network page renders network_hide_subsite_menu_row' );
$assert( false !== strpos( $net_html, 'data-wenpai-ms-lock-key="primary_engine"' ), 'GT2.7 Network page renders inline network_lock_toggle' );
$assert( false !== strpos( $net_html, '文派多站点' ) && false === strpos( $net_html, '文派' . '站群' ), 'GT2.8 Network page uses canonical WenPai Multisite brand term' );

WPCaptcha_Multisite_Store::set_subsite_menu_hidden( true );
$GLOBALS['wpc_gt']['is_network'] = false;
$GLOBALS['wpc_gt']['caps']['manage_network_options'] = false;
$assert( true === WPCaptcha_Multisite_Store::should_hide_subsite_menu(), 'GT2.9 should_hide_subsite_menu() is true for subsite admin' );
Wenpai_Admin_Menu::reset_for_tests();
$assert( false === $admin->register_menu(), 'GT2.10 Subsite menu hidden when hide-subsite-menu policy is ON' );
$GLOBALS['wpc_gt']['caps']['manage_network_options'] = true;
$assert( false === WPCaptcha_Multisite_Store::should_hide_subsite_menu(), 'GT2.11 Super Admin retains menu visibility' );
WPCaptcha_Multisite_Store::set_subsite_menu_hidden( false );

WPCaptcha_Multisite_Store::register_cleanup_hook();
do_action( 'wp_delete_site', (object) array( 'blog_id' => 2 ) );
$assert( ! isset( $GLOBALS['wpc_gt']['blog_options'][2][ WPCaptcha_Options::OPTION_NAME ] ), 'GT2.12 wp_delete_site cleans deleted subsite options' );

// === 3. DemoFixtures (DEMO-STD-2026-21) ===
$GLOBALS['wpc_gt']['is_multisite'] = false;
$GLOBALS['wpc_gt']['current_blog'] = 1;
$GLOBALS['wpc_gt']['blog_options'] = array(
	1 => array(
		WPCaptcha_Options::OPTION_NAME => array_merge( WPCaptcha_Options::get_defaults(), array(
			'primary_engine'    => 'turnstile',
			'turnstile_site_key' => 'orig_ts_pk_888',
		) ),
	),
	2 => array(),
);
$GLOBALS['wpc_gt']['site_options'] = array();

$GLOBALS['wpc_gt']['env_type'] = 'production';
$prod_err = WPCaptcha_Demo_Fixtures::seed( 'demo', false );
$assert( is_wp_error( $prod_err ) && 'wpcaptcha_demo_prod_blocked' === $prod_err->get_error_code(), 'GT3.1 DemoFixtures::seed refuses production without --allow-prod' );
$prod_ok = WPCaptcha_Demo_Fixtures::seed( 'demo', true );
$assert( ! is_wp_error( $prod_ok ) && 'demo' === $prod_ok['state'], 'GT3.2 DemoFixtures::seed allows production with --allow-prod' );
$GLOBALS['wpc_gt']['env_type'] = 'local';

$err_res = WPCaptcha_Demo_Fixtures::seed( 'error' );
$assert( ! is_wp_error( $err_res ) && 'error' === $err_res['state'], 'GT3.3 DemoFixtures::seed(error) activates circuit-open error state' );
$assert( true === $plugin->engine_manager->is_circuit_open( 'wordyeah' ), 'GT3.4 Error state opens wordyeah circuit breaker offline' );
$bkp = get_option( WPCaptcha_Demo_Fixtures::BACKUP_OPTION );
$assert( 'orig_ts_pk_888' === ( $bkp['site'][ WPCaptcha_Options::OPTION_NAME ]['value']['turnstile_site_key'] ?? '' ), 'GT3.5 Second seed preserves initial backup snapshot idempotently' );

$GLOBALS['wpc_gt']['is_multisite'] = true;
$ms_res = WPCaptcha_Demo_Fixtures::seed( 'multisite' );
$assert( ! is_wp_error( $ms_res ) && 'multisite' === $ms_res['state'], 'GT3.6 DemoFixtures::seed(multisite) seeds network defaults & locks' );
$assert( in_array( 'wordyeah_site_key', WPCaptcha_Multisite_Store::get_locked_keys(), true ), 'GT3.7 Multisite fixture locks wordyeah_site_key' );

$rst = WPCaptcha_Demo_Fixtures::reset();
$assert( ! is_wp_error( $rst ) && false === $rst['active'] && false === $rst['has_backup'], 'GT3.8 DemoFixtures::reset clears active status and backup' );
$restored = get_option( WPCaptcha_Options::OPTION_NAME );
$assert( 'orig_ts_pk_888' === ( $restored['turnstile_site_key'] ?? '' ) && 'turnstile' === ( $restored['primary_engine'] ?? '' ), 'GT3.9 DemoFixtures::reset restores exact pre-demo settings' );
$leftovers = array_filter( array_keys( $GLOBALS['wpc_gt']['blog_options'][1] ), static function ( $k ) { return 0 === strpos( (string) $k, '_wpcaptcha_demo_' ); } );
$assert( empty( $leftovers ), 'GT3.10 Zero _wpcaptcha_demo_* keys remain after reset' );

// === 4. Declarative .tushuo/wpcaptcha.json, Selectors & Line Budgets ===
$recipe_file = $root . '/.tushuo/wpcaptcha.json';
$assert( is_file( $recipe_file ), 'GT4.1 .tushuo/wpcaptcha.json exists' );
$recipe = json_decode( (string) file_get_contents( $recipe_file ), true );
$assert( is_array( $recipe ) && 'tutorial' === ( $recipe['preset'] ?? '' ) && 4 === count( $recipe['shots'] ?? array() ), 'GT4.2 .tushuo/wpcaptcha.json defines 4 tutorial shots' );

$GLOBALS['wpc_gt']['is_multisite'] = false;
WPCaptcha_Demo_Fixtures::seed( 'demo' );
$render_tab = static function ( $tab ) use ( $admin ) {
	$_GET['tab'] = $tab;
	ob_start();
	$admin->render_page();
	return (string) ob_get_clean();
};
$ov_html   = $render_tab( 'overview' );
$eng_html  = $render_tab( 'engines' );
$form_html = $render_tab( 'forms' );
$help_html = $render_tab( 'help' );
WPCaptcha_Demo_Fixtures::reset();

$assert( false !== strpos( $ov_html, 'id="wpcaptcha-overview-status"' ) && false !== strpos( $ov_html, 'id="wpcaptcha-overview-metrics"' ) && false !== strpos( $ov_html, 'id="wpcaptcha-overview-ecosystem"' ), 'GT4.3 Overview tab matches tushuo selectors' );
$assert( false !== strpos( $eng_html, 'id="wpcaptcha-wordyeah_site_key"' ) && false !== strpos( $eng_html, 'id="wpcaptcha-client_fallback"' ) && false !== strpos( $eng_html, 'id="wpcaptcha-fail_open_l1"' ), 'GT4.4 Engines tab matches tushuo selectors' );
$assert( false !== strpos( $form_html, 'id="wpcaptcha-form-login"' ) && false !== strpos( $form_html, 'id="wpcaptcha-form-comment"' ) && false !== strpos( $form_html, 'id="wpcaptcha-form-woocommerce"' ), 'GT4.5 Forms tab matches tushuo selectors' );
$assert( false !== strpos( $help_html, 'data-wenpai-telemetry-card="1"' ) && false !== strpos( $help_html, 'id="wpcaptcha-affiliated-synergy"' ), 'GT4.6 Help tab renders D-54 telemetry card and synergy selector' );

$masks = array_column( $recipe['shots'][1]['masks'] ?? array(), 'sel' );
$assert( in_array( '#wpcaptcha-wordyeah_secret_key', $masks, true ) && in_array( '#wpcaptcha-turnstile_secret_key', $masks, true ) && in_array( '#wpcaptcha-recaptcha_secret_key', $masks, true ), 'GT4.7 .tushuo/wpcaptcha.json masks secret key inputs' );
$assert( false !== strpos( (string) file_get_contents( $root . '/.distignore' ), '.tushuo' ), 'GT4.8 .distignore excludes .tushuo' );

foreach ( array(
	'wpcaptcha.php'                                    => 500,
	'uninstall.php'                                    => 500,
	'includes/class-wpcaptcha-options.php'             => 500,
	'includes/class-wpcaptcha-multisite-store.php'     => 500,
	'includes/class-wpcaptcha-telemetry.php'           => 500,
	'includes/admin/class-wpcaptcha-admin.php'         => 500,
	'includes/admin/class-wpcaptcha-multisite-ui.php'  => 500,
	'includes/admin/class-wpcaptcha-admin-overview.php'=> 500,
	'includes/admin/class-wpcaptcha-admin-engines.php' => 500,
	'includes/admin/class-wpcaptcha-admin-forms.php'   => 500,
	'includes/admin/class-wpcaptcha-admin-help.php'    => 500,
	'includes/demo/class-wpcaptcha-demo-catalog.php'   => 320,
	'includes/demo/class-wpcaptcha-demo-fixtures.php'  => 320,
	'includes/demo/class-wpcaptcha-demo-cli.php'       => 320,
) as $rel => $cap ) {
	$n = count( file( $root . '/' . $rel ) ?: array() );
	$assert( $n <= $cap, "GT4.9 {$rel} <= {$cap}L (actual {$n}L)" );
}
$assert( empty( $php_issues ), 'GT4.10 Zero PHP warnings/notices: ' . implode( '; ', $php_issues ) );

@rmdir( $content );
@rmdir( $tmp_base );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
