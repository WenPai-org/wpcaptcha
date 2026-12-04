<?php
/**
 * Captcha engine contract implemented by WordYeah, Turnstile, and reCAPTCHA engines.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! interface_exists( 'WPCaptcha_Engine_Interface' ) ) {

	interface WPCaptcha_Engine_Interface {

		/**
		 * Unique engine slug (wordyeah, turnstile, recaptcha).
		 *
		 * @return string
		 */
		public function get_id();

		/**
		 * Human-readable engine label.
		 *
		 * @return string
		 */
		public function get_label();

		/**
		 * Whether the engine has minimum configuration to execute.
		 *
		 * @return bool
		 */
		public function is_configured();

		/**
		 * Default POST field name carrying the client challenge response token.
		 *
		 * @return string
		 */
		public function get_token_field_name();

		/**
		 * Render HTML container markup for the engine widget.
		 *
		 * @param array $args Optional rendering options.
		 * @return string
		 */
		public function render_widget( array $args = array() );

		/**
		 * Verify a submitted token against the upstream engine endpoint.
		 *
		 * Returns an associative array:
		 * - success (bool)
		 * - engine (string)
		 * - error_code (string)
		 * - error_message (string)
		 * - transport_error (bool)
		 * - http_status (int)
		 * - endpoint (string)
		 *
		 * @param string $token   Client-supplied token.
		 * @param array  $context Optional verification context.
		 * @return array
		 */
		public function verify( $token, array $context = array() );

		/**
		 * Return public endpoints to probe during doctor diagnostics (no secrets).
		 *
		 * @return array
		 */
		public function get_health_endpoints();
	}
}
