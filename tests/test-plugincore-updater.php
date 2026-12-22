<?php
/**
 * Standalone offline unit tests for WPCaptcha PluginCore UpdaterClient and EcoServiceGuard adoption.
 *
 * Run: php tests/test-plugincore-updater.php
 *
 * @package WPCaptcha
 */

define( 'ABSPATH', '/tmp/wp/' );
define( 'WPCAPTCHA_TESTING', true );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'WPCAPTCHA_DIR', dirname( __DIR__ ) . '/' );
define( 'WPCAPTCHA_VERSION', '1.0.2' );

$GLOBALS['wpc_upd_filters']    = array();
$GLOBALS['wpc_upd_actions']    = array();
$GLOBALS['wpc_upd_transients'] = array();
$GLOBALS['wpc_upd_options']    = array();
$GLOBALS['wpc_upd_overrides']  = array();
$GLOBALS['wpc_upd_brand']      = '';

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
		$GLOBALS['wpc_upd_filters'][ $hook ][] = array( $cb, $prio, $args );
		return true;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
		$GLOBALS['wpc_upd_actions'][ $hook ][] = array( $cb, $prio, $args );
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		unset( $args );
		if ( array_key_exists( $hook, $GLOBALS['wpc_upd_overrides'] ) ) {
			return $GLOBALS['wpc_upd_overrides'][ $hook ];
		}
		if ( 'wenpai_plugin_display' === $hook && '' !== $GLOBALS['wpc_upd_brand'] ) {
			return array(
				'brand'      => $GLOBALS['wpc_upd_brand'],
				'whitelabel' => true,
			);
		}
		return $value;
	}
}
if ( ! function_exists( 'get_site_transient' ) ) {
	function get_site_transient( $key ) {
		return array_key_exists( $key, $GLOBALS['wpc_upd_transients'] ) ? $GLOBALS['wpc_upd_transients'][ $key ] : false;
	}
}
if ( ! function_exists( 'set_site_transient' ) ) {
	function set_site_transient( $key, $val, $ttl = 0 ) {
		unset( $ttl );
		$GLOBALS['wpc_upd_transients'][ $key ] = $val;
		return true;
	}
}
if ( ! function_exists( 'delete_site_transient' ) ) {
	function delete_site_transient( $key ) {
		unset( $GLOBALS['wpc_upd_transients'][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return array_key_exists( $key, $GLOBALS['wpc_upd_options'] ) ? $GLOBALS['wpc_upd_options'][ $key ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $val, $autoload = null ) {
		unset( $autoload );
		$GLOBALS['wpc_upd_options'][ $key ] = $val;
		return true;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $html ) {
		return preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $html );
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return (string) $url;
	}
}

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $msg ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$msg}\n";
	} else {
		++$failed;
		echo "[FAIL] {$msg}\n";
	}
};

// 1. Plugin Core boots via lib/wenpai-admin-ui/core/load.php.
require_once WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/core/load.php';
wenpai_plugin_core_boot();
$assert( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ), 'PC1.1 UpdaterClient boots via lib/wenpai-admin-ui/core/load.php' );
$assert( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ), 'PC1.2 EcoServiceGuard boots via lib/wenpai-admin-ui/core/load.php' );

require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-eco-guard.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-updater.php';

// 2. WPCaptcha_Updater delegates to UpdaterClient and registers hooks.
$captured_url = '';
$transport    = static function ( string $url, array $args ) use ( &$captured_url ): array {
	unset( $args );
	$captured_url = $url;
	if ( false !== strpos( $url, '/update-check' ) ) {
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'plugins' => array(
						'wpcaptcha/wpcaptcha.php' => array(
							'slug'    => 'wpcaptcha',
							'version' => '1.0.3',
							'url'     => 'https://wpcy.com/captcha',
							'package' => 'https://updates.wenpai.net/releases/wpcaptcha-1.0.3.zip',
							'icons'   => array(
								'svg' => 'https://updates.wenpai.net/bad.svg',
								'2x'  => 'https://updates.wenpai.net/icon-256.png',
							),
						),
					),
				)
			),
		);
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode(
			array(
				'name'    => '文派验证码',
				'slug'    => 'wpcaptcha',
				'version' => '1.0.3',
			)
		),
	);
};

$updater = new WPCaptcha_Updater( 'wpcaptcha/wpcaptcha.php', '1.0.2', array( 'transport' => $transport ) );
$assert( $updater->client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'PC2.1 WPCaptcha_Updater delegates to UpdaterClient' );
$assert( $updater->is_registered(), 'PC2.2 WPCaptcha_Updater registers hooks when not overridden' );
$assert( ! empty( $GLOBALS['wpc_upd_filters']['update_plugins_updates.wenpai.net'] ), 'PC2.3 registers update_plugins_updates.wenpai.net' );
$assert( ! empty( $GLOBALS['wpc_upd_filters']['plugins_api'] ), 'PC2.4 registers plugins_api' );
$assert( ! empty( $GLOBALS['wpc_upd_filters']['upgrader_pre_download'] ), 'PC2.5 registers upgrader_pre_download integrity guard' );
$assert( ! empty( $GLOBALS['wpc_upd_actions']['upgrader_process_complete'] ), 'PC2.6 registers upgrader_process_complete action' );

// 3. check_update and plugin_info with whitelabel brand_callback.
$upd = $updater->check_update( false, array(), 'wpcaptcha/wpcaptcha.php', array( 'zh_CN' ) );
$assert( 'https://updates.wenpai.net/api/v1/update-check' === $captured_url, 'PC3.1 update-check hits updates.wenpai.net/api/v1/update-check' );
$assert( is_object( $upd ) && '1.0.3' === ( $upd->new_version ?? '' ), 'PC3.2 check_update returns newer version payload' );
$assert( is_object( $upd ) && ! isset( $upd->icons['svg'] ) && isset( $upd->icons['2x'] ), 'PC3.3 check_update strips svg icon' );

$GLOBALS['wpc_upd_brand'] = '企业专属人机盾';
$info                     = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'wpcaptcha' ) );
$assert( is_object( $info ) && '企业专属人机盾' === ( $info->name ?? '' ), 'PC3.4 plugin_info applies whitelabel brand_callback' );
$GLOBALS['wpc_upd_brand'] = '';

// 4. Cooperative override filters.
$GLOBALS['wpc_upd_filters']   = array();
$GLOBALS['wpc_upd_overrides'] = array( 'wpcaptcha_updater_override' => true );
$y1                           = new WPCaptcha_Updater( 'wpcaptcha/wpcaptcha.php', '1.0.2' );
$assert( ! $y1->is_registered() && empty( $GLOBALS['wpc_upd_filters']['update_plugins_updates.wenpai.net'] ), 'PC4.1 yields on wpcaptcha_updater_override' );

$GLOBALS['wpc_upd_filters']   = array();
$GLOBALS['wpc_upd_overrides'] = array( 'wenpai_updater_override' => true );
$y2                           = new WPCaptcha_Updater( 'wpcaptcha/wpcaptcha.php', '1.0.2' );
$assert( ! $y2->is_registered() && empty( $GLOBALS['wpc_upd_filters']['update_plugins_updates.wenpai.net'] ), 'PC4.2 yields on wenpai_updater_override' );
$GLOBALS['wpc_upd_overrides'] = array();

// 5. WPCaptcha_Eco_Guard validates canonical catalog IDs and locks Tier-0 services.
$catalog_ids = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
$all_valid   = true;
foreach ( WPCaptcha_Eco_Guard::DECLARED_SERVICES as $sid ) {
	if ( ! in_array( $sid, $catalog_ids, true ) ) {
		$all_valid = false;
	}
}
$assert( $all_valid, 'PC5.1 all WPCaptcha_Eco_Guard declared services exist in EcosystemCatalog' );
$guard = WPCaptcha_Eco_Guard::guard( true );
$assert( $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard, 'PC5.2 WPCaptcha_Eco_Guard returns EcoServiceGuard instance' );
$assert( true === WPCaptcha_Eco_Guard::is_enabled( 'wpbridge_updates' ), 'PC5.3 Tier-0 wpbridge_updates is enabled' );
$assert( true === WPCaptcha_Eco_Guard::is_enabled( 'wordyeah_edge_sync' ), 'PC5.4 Tier-0 wordyeah_edge_sync is enabled' );
$assert( true === WPCaptcha_Eco_Guard::is_enabled( 'wenpai_license' ), 'PC5.5 Tier-0 wenpai_license is enabled' );
$assert( false === WPCaptcha_Eco_Guard::is_enabled( 'unknown_service_id' ), 'PC5.6 undeclared service IDs default to disabled' );
$t0_err = $guard->set_service_enabled( 'wordyeah_edge_sync', false );
$assert( is_wp_error( $t0_err ) && 'wenpai_tier0_locked' === $t0_err->get_error_code(), 'PC5.7 Tier-0 wordyeah_edge_sync cannot be disabled' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
