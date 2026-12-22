<?php
/**
 * Canonical WenPai ecosystem service guard for WPCaptcha.
 *
 * Wraps `\WenPai\PluginCore\Ecosystem\EcoServiceGuard` for the canonical
 * EcosystemCatalog service IDs genuinely consumed by WPCaptcha.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Eco_Guard', false ) ) {

	/**
	 * Shared EcoServiceGuard accessor for WPCaptcha canonical services.
	 */
	class WPCaptcha_Eco_Guard {

		const OPTION_KEY = 'wpcaptcha_eco_services';

		/**
		 * Canonical WenPai EcosystemCatalog service IDs consumed by WPCaptcha.
		 *
		 * @var array<int, string>
		 */
		const DECLARED_SERVICES = array(
			'wpbridge_updates',
			'wordyeah_edge_sync',
			'wenpai_license',
		);

		/**
		 * Cached EcoServiceGuard singleton.
		 *
		 * @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
		 */
		private static $guard = null;

		/**
		 * Return the shared EcoServiceGuard instance when Plugin Core is available.
		 *
		 * @param bool $fresh Force re-instantiation (for isolated unit tests).
		 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
		 */
		public static function guard( $fresh = false ) {
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
				$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
				if ( is_readable( $core_loader ) ) {
					require_once $core_loader;
				}
				if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
					wenpai_plugin_core_boot();
				}
			}

			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
				return null;
			}

			if ( $fresh || null === self::$guard ) {
				self::$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
					'wpcaptcha',
					self::DECLARED_SERVICES,
					array(
						'option_key' => self::OPTION_KEY,
						'env_prefix' => 'WPCAPTCHA',
					)
				);
			}

			return self::$guard;
		}

		/**
		 * Check whether a declared canonical service is currently enabled.
		 *
		 * @param string $service_id Canonical EcosystemCatalog service ID.
		 * @return bool
		 */
		public static function is_enabled( $service_id ) {
			$guard = self::guard();
			if ( null === $guard ) {
				return in_array( (string) $service_id, self::DECLARED_SERVICES, true );
			}
			return $guard->is_service_enabled( (string) $service_id );
		}

		/**
		 * Return boolean enabled states for all declared canonical services.
		 *
		 * @return array<string, bool>
		 */
		public static function states() {
			$out = array();
			foreach ( self::DECLARED_SERVICES as $sid ) {
				$out[ $sid ] = self::is_enabled( $sid );
			}
			return $out;
		}
	}
}
