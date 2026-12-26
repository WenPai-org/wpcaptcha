<?php
/**
 * Public WordPress interoperability API following WenPai PLUGIN-INTEROP.md.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Interop' ) ) {

	class WPCaptcha_Interop {

		/**
		 * Active engine manager instance.
		 *
		 * @var WPCaptcha_Engine_Manager|null
		 */
		private static $manager = null;

		/**
		 * Active ecosystem helper instance.
		 *
		 * @var WPCaptcha_Ecosystem|null
		 */
		private static $ecosystem = null;

		/**
		 * Supported capability flags.
		 *
		 * @var array
		 */
		private static $capabilities = array(
			'wordyeah',
			'turnstile',
			'recaptcha',
			'dual_fallback',
			'failopen_l1',
			'circuit_breaker',
			'abilities',
			'cli',
		);

		/**
		 * Bind runtime instances during plugin boot.
		 *
		 * @param WPCaptcha_Engine_Manager $manager   Engine manager.
		 * @param WPCaptcha_Ecosystem      $ecosystem Ecosystem helper.
		 * @return void
		 */
		public static function set_runtime( WPCaptcha_Engine_Manager $manager, WPCaptcha_Ecosystem $ecosystem ) {
			self::$manager   = $manager;
			self::$ecosystem = $ecosystem;
		}

		/**
		 * Retrieve bound engine manager.
		 *
		 * @return WPCaptcha_Engine_Manager|null
		 */
		public static function get_manager() {
			return self::$manager;
		}

		/**
		 * Retrieve bound ecosystem helper.
		 *
		 * @return WPCaptcha_Ecosystem|null
		 */
		public static function get_ecosystem() {
			return self::$ecosystem;
		}

		/**
		 * Check whether WPCaptcha runtime is available.
		 *
		 * @return bool
		 */
		public static function is_available() {
			return null !== self::$manager;
		}

		/**
		 * Check whether WPCaptcha supports a named capability.
		 *
		 * @param string $capability Capability slug.
		 * @return bool
		 */
		public static function supports( $capability ) {
			$capability = strtolower( trim( (string) $capability ) );
			if ( '' === $capability ) {
				return false;
			}

			return in_array( $capability, self::$capabilities, true );
		}

		/**
		 * Build redacted status payload for CLI, REST, and WP 7.0 Abilities (zero secrets, zero PII).
		 *
		 * @return array
		 */
		public static function get_status_payload() {
			if ( null === self::$manager ) {
				return array(
					'available' => false,
					'version'   => defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.0',
				);
			}

			$options = self::$manager->get_options();
			$public  = $options->get_public_snapshot();
			$engines = array();

			foreach ( self::$manager->get_engines() as $id => $engine ) {
				$engines[ $id ] = array(
					'id'         => $engine->get_id(),
					'label'      => $engine->get_label(),
					'configured' => $engine->is_configured(),
				);
			}

			return array(
				'available'       => true,
				'version'         => defined( 'WPCAPTCHA_VERSION' ) ? WPCAPTCHA_VERSION : '1.0.0',
				'primary_engine'  => $public['primary_engine'],
				'fallback_engine' => $public['fallback_engine'],
				'fail_open_l1'    => (bool) $public['fail_open_l1'],
				'timeouts'        => array(
					'client_ms'  => (int) $public['client_timeout_ms'],
					'server_sec' => (int) $public['server_timeout_sec'],
				),
				'engines'         => $engines,
				'circuit_breaker' => self::$manager->get_circuit_status(),
				'daily_stats'     => self::$manager->get_daily_stats(),
				'failopen_count'  => self::$manager->get_failopen_count(),
				'settings'        => $public,
				'ecosystem'       => null !== self::$ecosystem ? self::$ecosystem->get_status_summary() : array(),
			);
		}
	}
}

if ( ! function_exists( 'wpcaptcha_is_available' ) ) {
	/**
	 * Probe whether WPCaptcha is booted and ready for inter-plugin calls.
	 *
	 * @return bool
	 */
	function wpcaptcha_is_available() {
		return WPCaptcha_Interop::is_available();
	}
}

if ( ! function_exists( 'wpcaptcha_supports' ) ) {
	/**
	 * Probe whether WPCaptcha supports a specific capability.
	 *
	 * @param string $capability Capability slug (e.g. wordyeah, turnstile, recaptcha, dual_fallback, failopen_l1).
	 * @return bool
	 */
	function wpcaptcha_supports( $capability ) {
		return WPCaptcha_Interop::supports( (string) $capability );
	}
}

if ( ! function_exists( 'wpcaptcha_verify_token' ) ) {
	/**
	 * Verify a captcha token. Strictly returns true on success or WP_Error on failure (never false).
	 *
	 * @param string $token   Client challenge response token.
	 * @param array  $context Optional verification context (payload, engine, action, now).
	 * @return true|WP_Error
	 */
	function wpcaptcha_verify_token( $token, array $context = array() ) {
		$manager = WPCaptcha_Interop::get_manager();
		if ( null === $manager ) {
			return new WP_Error(
				'wpcaptcha_not_initialized',
				class_exists( 'WPCaptcha_Engine_Manager', false )
					? WPCaptcha_Engine_Manager::localize_error_message( 'wpcaptcha_not_initialized' )
					: '验证服务暂时繁忙，请刷新重试。'
			);
		}

		$result = $manager->verify_request( (string) $token, $context );
		if ( true === $result ) {
			return true;
		}
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_Error(
			'wpcaptcha_verification_failed',
			class_exists( 'WPCaptcha_Engine_Manager', false )
				? WPCaptcha_Engine_Manager::localize_error_message( 'wpcaptcha_verification_failed' )
				: '人机验证未通过，请刷新后重试。'
		);
	}
}

if ( ! function_exists( 'wpcaptcha_render_widget' ) ) {
	/**
	 * Render the configured captcha widget HTML alongside L1 hidden guard fields.
	 *
	 * @param array $args Optional rendering arguments.
	 * @return string
	 */
	function wpcaptcha_render_widget( array $args = array() ) {
		$manager = WPCaptcha_Interop::get_manager();
		if ( null === $manager ) {
			return '';
		}

		return $manager->render_widget( $args );
	}
}
