<?php
/**
 * Plugin Name: 文派验证
 * Plugin URI: https://wpcy.com/captcha
 * Description: 文派验证（WPCaptcha）：多源人机验证聚合盾，内置原生无言验证（零外部域名依赖），支持 Turnstile 与 reCAPTCHA.net 超时自动兜底及熔断防锁死保护。
 * Version: 1.0.2
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpcaptcha
 * Domain Path: /languages
 * Update URI: https://updates.wenpai.net
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! defined( 'WPCAPTCHA_VERSION' ) ) {
	define( 'WPCAPTCHA_VERSION', '1.0.2' );
}
if ( ! defined( 'WPCAPTCHA_FILE' ) ) {
	define( 'WPCAPTCHA_FILE', __FILE__ );
}
if ( ! defined( 'WPCAPTCHA_DIR' ) ) {
	define( 'WPCAPTCHA_DIR', dirname( __FILE__ ) . '/' );
}
if ( ! defined( 'WPCAPTCHA_URL' ) ) {
	define(
		'WPCAPTCHA_URL',
		function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : ''
	);
}

// Load WenPai Plugin Core at top level across admin, cron, REST, and CLI contexts.
if ( file_exists( WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/core/load.php' ) ) {
	require_once WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/core/load.php';
}

// Load WenPai Admin UI kit at top level only in admin context when present.
if (
	function_exists( 'is_admin' )
	&& is_admin()
	&& file_exists( WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/php/load.php' )
) {
	require_once WPCAPTCHA_DIR . 'lib/wenpai-admin-ui/php/load.php';
}

// Core Lane 1 classes.
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-options.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-multisite-store.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-telemetry.php';
require_once WPCAPTCHA_DIR . 'includes/demo/class-wpcaptcha-demo-catalog.php';
require_once WPCAPTCHA_DIR . 'includes/demo/class-wpcaptcha-demo-fixtures.php';
require_once WPCAPTCHA_DIR . 'includes/demo/class-wpcaptcha-demo-cli.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-ecosystem.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-failopen-l1.php';
require_once WPCAPTCHA_DIR . 'includes/engines/interface-wpcaptcha-engine.php';
require_once WPCAPTCHA_DIR . 'includes/engines/class-engine-wordyeah.php';
require_once WPCAPTCHA_DIR . 'includes/engines/class-engine-turnstile.php';
require_once WPCAPTCHA_DIR . 'includes/engines/class-engine-recaptcha.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-engine-manager.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-interop.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-cli.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-abilities.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-eco-guard.php';
require_once WPCAPTCHA_DIR . 'includes/class-wpcaptcha-updater.php';

if ( ! class_exists( 'WPCaptcha_Plugin' ) ) {

	class WPCaptcha_Plugin {

		/**
		 * Singleton instance.
		 *
		 * @var WPCaptcha_Plugin|null
		 */
		private static $instance = null;

		/**
		 * Options repository.
		 *
		 * @var WPCaptcha_Options
		 */
		public $options;

		/**
		 * Ecosystem helper.
		 *
		 * @var WPCaptcha_Ecosystem
		 */
		public $ecosystem;

		/**
		 * Fail-Open L1 guard.
		 *
		 * @var WPCaptcha_FailOpen_L1
		 */
		public $failopen_l1;

		/**
		 * Multi-engine dispatcher.
		 *
		 * @var WPCaptcha_Engine_Manager
		 */
		public $engine_manager;

		/**
		 * Form integration manager.
		 *
		 * @var WPCaptcha_Integration_Manager|null
		 */
		public $integration_manager = null;

		/**
		 * Admin UI controller.
		 *
		 * @var WPCaptcha_Admin|null
		 */
		public $admin = null;

		/**
		 * Boot and return the plugin singleton.
		 *
		 * @return WPCaptcha_Plugin
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Constructor.
		 */
		private function __construct() {
			$this->options        = new WPCaptcha_Options();
			$this->failopen_l1    = new WPCaptcha_FailOpen_L1();
			$this->engine_manager = new WPCaptcha_Engine_Manager( $this->options, $this->failopen_l1 );
			$this->ecosystem      = new WPCaptcha_Ecosystem( $this->options, $this->engine_manager );

			WPCaptcha_Interop::set_runtime( $this->engine_manager, $this->ecosystem );
			WPCaptcha_Multisite_Store::init();
			WPCaptcha_Telemetry::init();
			$this->ecosystem->register_hooks();
			WPCaptcha_Telemetry::register_suite( $this->ecosystem );
			WPCaptcha_CLI::register();
			if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
				WP_CLI::add_command( 'wpcaptcha demo', 'WPCaptcha_Demo_CLI_Command' );
			}
			WPCaptcha_Abilities::init();

			$this->load_optional_modules();

			if ( function_exists( 'load_plugin_textdomain' ) && function_exists( 'plugin_basename' ) ) {
				$load_i18n = static function () {
					load_plugin_textdomain( 'wpcaptcha', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
				};
				if ( function_exists( 'add_action' ) && ( ! function_exists( 'did_action' ) || ! did_action( 'init' ) ) ) {
					add_action( 'init', $load_i18n, 1 );
				} else {
					$load_i18n();
				}
			}

			if ( class_exists( 'WPCaptcha_Integration_Manager' ) ) {
				$this->integration_manager = new WPCaptcha_Integration_Manager();
				if ( function_exists( 'add_action' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
					$this->integration_manager->init();
				}
			}

			if ( function_exists( 'is_admin' ) && is_admin() && class_exists( 'WPCaptcha_Admin' ) ) {
				$this->admin = new WPCaptcha_Admin( $this->options, $this->engine_manager, $this->ecosystem );
				if ( function_exists( 'add_action' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
					$this->admin->init();
					if ( function_exists( 'is_multisite' ) && is_multisite() && class_exists( 'WPCaptcha_Multisite_UI' ) ) {
						( new WPCaptcha_Multisite_UI( $this->ecosystem ) )->init();
					}
				}
			}

			if ( function_exists( 'do_action' ) ) {
				do_action( 'wpcaptcha_boot', $this );
			}
		}

		/**
		 * Defensively load optional Lane 2/3 integration and admin modules when present.
		 *
		 * @return void
		 */
		private function load_optional_modules() {
			$load_admin = ( function_exists( 'is_admin' ) && is_admin() ) || defined( 'WPCAPTCHA_TESTING' );

			$optional_files = array(
				WPCAPTCHA_DIR . 'includes/integrations/class-wpcaptcha-integrations.php',
			);
			if ( $load_admin ) {
				$optional_files[] = WPCAPTCHA_DIR . 'includes/admin/class-wpcaptcha-admin.php';
			}

			foreach ( $optional_files as $file ) {
				if ( file_exists( $file ) ) {
					require_once $file;
				}
			}

			$optional_dirs = array(
				WPCAPTCHA_DIR . 'includes/integrations',
			);
			if ( $load_admin ) {
				$optional_dirs[] = WPCAPTCHA_DIR . 'includes/admin';
			}

			foreach ( $optional_dirs as $dir ) {
				if ( ! is_dir( $dir ) ) {
					continue;
				}
				$matches = glob( $dir . '/*.php' );
				if ( ! is_array( $matches ) ) {
					continue;
				}
				sort( $matches );
				foreach ( $matches as $php_file ) {
					if ( file_exists( $php_file ) ) {
						require_once $php_file;
					}
				}
			}
		}
	}
}

if ( ! function_exists( 'wpcaptcha_boot_plugin' ) ) {
	/**
	 * Initialize WPCaptcha plugin instance.
	 *
	 * @return WPCaptcha_Plugin
	 */
	function wpcaptcha_boot_plugin() {
		return WPCaptcha_Plugin::instance();
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', 'wpcaptcha_boot_plugin', 10 );
	if ( ! defined( 'WPCAPTCHA_TESTING' ) ) {
		add_action( 'plugins_loaded', array( 'WPCaptcha_Updater', 'boot' ), 20 );
		if ( function_exists( 'register_deactivation_hook' ) ) {
			register_deactivation_hook( __FILE__, static function () {
				if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
					wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpcaptcha' );
				}
			} );
		}
	}
} else {
	wpcaptcha_boot_plugin();
}

// Bisheng Open Plugin Editable Contract v1.0 (zero lock-in; lazy path registration only).
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'bisheng_plugin_manifests', static function ( $manifests ) {
		if ( is_array( $manifests ) ) {
			$manifests['wpcaptcha'] = __DIR__ . '/bisheng.json';
		}
		return $manifests;
	} );
}
