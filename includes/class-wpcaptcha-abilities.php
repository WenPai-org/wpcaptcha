<?php
/**
 * WordPress 7.0 Abilities API registration for WPCaptcha.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Abilities' ) ) {

	class WPCaptcha_Abilities {

		/**
		 * Hook ability registration onto wp_abilities_api_init.
		 *
		 * @return void
		 */
		public static function init() {
			if ( function_exists( 'add_action' ) ) {
				add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
			}
		}

		/**
		 * Register wpcaptcha/get-status and wpcaptcha/verify-token when Abilities API exists.
		 *
		 * @return bool True if registration ran, false if WP Abilities API is absent.
		 */
		public static function register_abilities() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return false;
			}

			wp_register_ability(
				'wpcaptcha/get-status',
				array(
					'label'               => 'Get WPCaptcha Status',
					'description'         => 'Returns active captcha engine, circuit breaker state, Fail-Open L1 status, and non-PII daily metrics without exposing secrets.',
					'input_schema'        => array(
						'type'       => 'object',
						'properties' => array(),
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'available'       => array( 'type' => 'boolean' ),
							'version'         => array( 'type' => 'string' ),
							'primary_engine'  => array( 'type' => 'string' ),
							'fallback_engine' => array( 'type' => 'string' ),
							'fail_open_l1'    => array( 'type' => 'boolean' ),
						),
					),
					'execute_callback'    => array( __CLASS__, 'execute_get_status' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			wp_register_ability(
				'wpcaptcha/verify-token',
				array(
					'label'               => 'Verify WPCaptcha Token',
					'description'         => 'Verifies a submitted captcha token through the active engine with fallback and Fail-Open L1 protection.',
					'input_schema'        => array(
						'type'       => 'object',
						'required'   => array( 'token' ),
						'properties' => array(
							'token'  => array( 'type' => 'string' ),
							'engine' => array( 'type' => 'string' ),
							'action' => array( 'type' => 'string' ),
						),
					),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'verified'      => array( 'type' => 'boolean' ),
							'error_code'    => array( 'type' => 'string' ),
							'error_message' => array( 'type' => 'string' ),
						),
					),
					'execute_callback'    => array( __CLASS__, 'execute_verify_token' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);

			return true;
		}

		/**
		 * Permission callback requiring manage_options capability.
		 *
		 * @return bool
		 */
		public static function can_manage() {
			if ( function_exists( 'current_user_can' ) ) {
				return current_user_can( 'manage_options' );
			}

			return false;
		}

		/**
		 * Execute callback for wpcaptcha/get-status.
		 *
		 * @param array $input Optional input args.
		 * @return array
		 */
		public static function execute_get_status( $input = array() ) {
			return WPCaptcha_Interop::get_status_payload();
		}

		/**
		 * Execute callback for wpcaptcha/verify-token.
		 *
		 * @param array $input Ability input payload.
		 * @return array
		 */
		public static function execute_verify_token( $input = array() ) {
			$token   = isset( $input['token'] ) ? (string) $input['token'] : '';
			$context = array();
			if ( ! empty( $input['engine'] ) ) {
				$context['engine'] = (string) $input['engine'];
			}
			if ( ! empty( $input['action'] ) ) {
				$context['action'] = (string) $input['action'];
			}
			if ( isset( $input['payload'] ) && is_array( $input['payload'] ) ) {
				$context['payload'] = $input['payload'];
			}

			$result = wpcaptcha_verify_token( $token, $context );
			if ( true === $result ) {
				return array(
					'verified'      => true,
					'error_code'    => '',
					'error_message' => '',
				);
			}

			$code = ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) )
				? (string) $result->get_error_code()
				: 'wpcaptcha_verification_failed';
			$msg  = ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) )
				? (string) $result->get_error_message()
				: 'Captcha verification failed.';

			return array(
				'verified'      => false,
				'error_code'    => $code,
				'error_message' => $msg,
			);
		}
	}
}
