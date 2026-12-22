<?php
/**
 * WenPai Cloud Bridge self-updater adapter for WPCaptcha.
 *
 * Delegates `Update URI: https://updates.wenpai.net` update checks, plugin
 * details modal formatting, SHA-256 / Ed25519 integrity verification, and
 * negative caching to `\WenPai\PluginCore\Updater\UpdaterClient` while
 * supporting `wpcaptcha_updater_override` / `wenpai_updater_override` and
 * whitelabel branding via `WPCaptcha_Ecosystem`.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Updater', false ) ) {

	/**
	 * Thin adapter wrapping `\WenPai\PluginCore\Updater\UpdaterClient`.
	 */
	class WPCaptcha_Updater {

		const VERSION         = '1.0.0';
		const API_URL         = 'https://updates.wenpai.net/api/v1';
		const PLUGIN_HOME_URL = 'https://wpcy.com/captcha';

		/**
		 * Shared singleton instance.
		 *
		 * @var self|null
		 */
		private static $instance = null;

		/**
		 * Plugin basename (`wpcaptcha/wpcaptcha.php`).
		 *
		 * @var string
		 */
		private $plugin_file;

		/**
		 * Plugin directory slug (`wpcaptcha`).
		 *
		 * @var string
		 */
		private $slug;

		/**
		 * Installed plugin version.
		 *
		 * @var string
		 */
		private $version;

		/**
		 * Underlying Plugin Core UpdaterClient instance.
		 *
		 * @var \WenPai\PluginCore\Updater\UpdaterClient|null
		 */
		private $client = null;

		/**
		 * Whether WordPress update hooks were registered.
		 *
		 * @var bool
		 */
		private $registered = false;

		/**
		 * Boot shared singleton on `plugins_loaded@20` (after Plugin Core and WPCY).
		 *
		 * @return self
		 */
		public static function boot() {
			if ( null === self::$instance ) {
				$plugin_file    = ( defined( 'WPCAPTCHA_FILE' ) && function_exists( 'plugin_basename' ) )
					? plugin_basename( WPCAPTCHA_FILE )
					: 'wpcaptcha/wpcaptcha.php';
				$version        = defined( 'WPCAPTCHA_VERSION' ) ? (string) WPCAPTCHA_VERSION : self::VERSION;
				self::$instance = new self( $plugin_file, $version );
			}
			return self::$instance;
		}

		/**
		 * Construct updater and attach WordPress update hooks unless overridden.
		 *
		 * @param string               $plugin_file Plugin basename.
		 * @param string               $version     Installed version.
		 * @param array<string, mixed> $options     Optional UpdaterClient overrides (e.g. transport, plugins_root).
		 */
		public function __construct( $plugin_file, $version, array $options = array() ) {
			$this->plugin_file = ltrim( (string) $plugin_file, '/\\' );
			$dir               = dirname( $this->plugin_file );
			$this->slug        = ( '' !== $dir && '.' !== $dir ) ? $dir : 'wpcaptcha';
			$this->version     = (string) $version;

			self::ensure_core_loaded();

			if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
				$defaults = array(
					'slug'            => $this->slug,
					'home_url'        => self::PLUGIN_HOME_URL,
					'api_url'         => self::API_URL,
					'override_filter' => 'wpcaptcha_updater_override',
					'brand_callback'  => array( __CLASS__, 'resolve_whitelabel_brand' ),
				);
				if ( defined( 'WPCAPTCHA_DIR' ) ) {
					$defaults['plugins_root'] = dirname( rtrim( (string) WPCAPTCHA_DIR, '/\\' ) );
				}

				$this->client     = new \WenPai\PluginCore\Updater\UpdaterClient(
					$this->plugin_file,
					$this->version,
					array_merge( $defaults, $options )
				);
				$this->registered = $this->client->register();
			}
		}

		/**
		 * Ensure bundled WenPai Plugin Core is registered and booted when available.
		 *
		 * @return void
		 */
		public static function ensure_core_loaded() {
			if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
				return;
			}
			$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
			if ( ! class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
				wenpai_plugin_core_boot();
			}
		}

		/**
		 * Resolve active whitelabel brand name from WPCaptcha_Ecosystem or `wenpai_plugin_display`.
		 *
		 * @return string
		 */
		public static function resolve_whitelabel_brand() {
			if ( class_exists( 'WPCaptcha_Ecosystem', false ) ) {
				$eco     = new WPCaptcha_Ecosystem();
				$display = $eco->get_display();
				if ( ! empty( $display['whitelabel'] ) && ! empty( $display['brand'] ) && is_string( $display['brand'] ) ) {
					return trim( $display['brand'] );
				}
				return '';
			}
			if ( function_exists( 'apply_filters' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite hook.
				$display = apply_filters( 'wenpai_plugin_display', array(), 'wpcaptcha' );
				if ( is_array( $display ) && ! empty( $display['brand'] ) && is_string( $display['brand'] ) ) {
					$brand = trim( $display['brand'] );
					if ( '' !== $brand && '文派验证码' !== $brand && 'WPCaptcha' !== $brand ) {
						return $brand;
					}
				}
			}
			return '';
		}

		/**
		 * Expose underlying Plugin Core UpdaterClient instance.
		 *
		 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
		 */
		public function client() {
			return $this->client;
		}

		/**
		 * Whether WordPress update hooks were registered.
		 *
		 * @return bool
		 */
		public function is_registered() {
			return $this->registered;
		}

		/**
		 * Delegate `update_plugins_updates.wenpai.net` update check to UpdaterClient.
		 *
		 * @param array<string, mixed>|object|false $update      Existing update payload.
		 * @param array<string, mixed>              $plugin_data Local plugin header data.
		 * @param string                            $plugin_file Plugin basename.
		 * @param string[]                          $locales     Installed locales.
		 * @return array<string, mixed>|object|false
		 */
		public function check_update( $update, array $plugin_data, $plugin_file, array $locales = array() ) {
			if ( (string) $plugin_file !== $this->plugin_file || null === $this->client ) {
				return $update;
			}
			if ( ! isset( $plugin_data['Version'] ) || '' === trim( (string) $plugin_data['Version'] ) ) {
				$plugin_data['Version'] = $this->version;
			}
			return $this->client->check_update( $update, $plugin_data, (string) $plugin_file, $locales );
		}

		/**
		 * Delegate `plugins_api` plugin details modal query to UpdaterClient.
		 *
		 * @param false|object|array<string, mixed> $result Existing result.
		 * @param string                            $action API action.
		 * @param object                            $args   Request arguments.
		 * @return false|object|array<string, mixed>
		 */
		public function plugin_info( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || $args->slug !== $this->slug || null === $this->client ) {
				return $result;
			}
			return $this->client->plugin_info( $result, (string) $action, $args );
		}
	}
}
