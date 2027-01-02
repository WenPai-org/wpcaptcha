<?php
/**
 * Cloudflare Turnstile captcha engine (strictly official Cloudflare endpoint, 3s timeout).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Engine_Turnstile' ) ) {

	class WPCaptcha_Engine_Turnstile implements WPCaptcha_Engine_Interface {

		const VERIFY_URL        = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
		const WIDGET_SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

		/**
		 * Options repository.
		 *
		 * @var WPCaptcha_Options
		 */
		private $options;

		/**
		 * Constructor.
		 *
		 * @param WPCaptcha_Options $options Options repository.
		 */
		public function __construct( WPCaptcha_Options $options ) {
			$this->options = $options;
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_id() {
			return 'turnstile';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_label() {
			return 'Cloudflare Turnstile';
		}

		/**
		 * {@inheritdoc}
		 */
		public function is_configured() {
			$site_key = trim( (string) $this->options->get( 'turnstile_site_key', '' ) );
			$secret   = trim( (string) $this->options->get( 'turnstile_secret_key', '' ) );

			return '' !== $site_key && '' !== $secret;
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_token_field_name() {
			return 'cf-turnstile-response';
		}

		/**
		 * {@inheritdoc}
		 */
		public function render_widget( array $args = array() ) {
			$site_key    = (string) $this->options->get( 'turnstile_site_key', '' );
			$timeout_ms  = (int) $this->options->get( 'client_timeout_ms', 3500 );
			$fallback    = isset( $args['fallback_engine'] )
				? (string) $args['fallback_engine']
				: (string) $this->options->get( 'fallback_engine', 'wordyeah' );
			if ( 'wordyeah' === $fallback ) {
				$wy_site   = trim( (string) $this->options->get( 'wordyeah_site_key', '' ) );
				$wy_secret = trim( (string) $this->options->get( 'wordyeah_secret_key', '' ) );
				if ( '' === $wy_site || '' === $wy_secret ) {
					$fallback = 'none';
				}
			}
			$action      = class_exists( 'WPCaptcha_Engine_WordYeah' )
				? WPCaptcha_Engine_WordYeah::extract_action( $args )
				: ( isset( $args['action'] ) && is_scalar( $args['action'] ) ? trim( (string) $args['action'] ) : '' );
			$action_attr = '' !== $action ? sprintf( ' data-action="%s"', self::esc_attr_safe( $action ) ) : '';

			return sprintf(
				'<div class="wpcaptcha-widget wpcaptcha-engine-turnstile cf-turnstile" data-engine="turnstile" data-sitekey="%s" data-script-url="%s" data-timeout-ms="%d" data-fallback-engine="%s"%s></div>',
				self::esc_attr_safe( $site_key ),
				self::esc_attr_safe( self::WIDGET_SCRIPT_URL ),
				$timeout_ms,
				self::esc_attr_safe( $fallback ),
				$action_attr
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function verify( $token, array $context = array() ) {
			$token = trim( (string) $token );
			if ( '' === $token ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'missing_token',
					'error_message'   => 'Missing Turnstile response token.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			$secret = trim( (string) $this->options->get( 'turnstile_secret_key', '' ) );
			if ( '' === $secret ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'missing_secret',
					'error_message'   => 'Turnstile secret key is not configured.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			if ( ! function_exists( 'wp_remote_post' ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'http_client_missing',
					'error_message'   => 'WordPress HTTP API is unavailable.',
					'transport_error' => true,
					'http_status'     => 0,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			$timeout = (int) $this->options->get( 'server_timeout_sec', 3 );
			$body    = array(
				'secret'   => $secret,
				'response' => $token,
			);
			if ( ! empty( $context['remote_ip'] ) && is_string( $context['remote_ip'] ) ) {
				$body['remoteip'] = $context['remote_ip'];
			}

			// wenpai-lint-disable-next-line no-sync-http-on-render -- Server-side POST token verification, not an admin GET render path.
			$response = wp_remote_post(
				self::VERIFY_URL,
				array(
					'timeout' => max( 1, $timeout ),
					'body'    => $body,
				)
			);

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'upstream_timeout',
					'error_message'   => $response->get_error_message(),
					'transport_error' => true,
					'http_status'     => 0,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			$status = function_exists( 'wp_remote_retrieve_response_code' )
				? (int) wp_remote_retrieve_response_code( $response )
				: 0;

			if ( $status >= 500 || 0 === $status ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'upstream_5xx',
					'error_message'   => sprintf( 'Turnstile upstream returned HTTP %d.', $status ),
					'transport_error' => true,
					'http_status'     => $status,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			$raw_body = function_exists( 'wp_remote_retrieve_body' )
				? (string) wp_remote_retrieve_body( $response )
				: '';
			$decoded  = json_decode( $raw_body, true );

			if ( is_array( $decoded ) && ! empty( $decoded['success'] ) ) {
				return array(
					'success'         => true,
					'engine'          => $this->get_id(),
					'error_code'      => '',
					'error_message'   => '',
					'transport_error' => false,
					'upstream_ok'     => true,
					'http_status'     => $status,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			$error_codes = ( is_array( $decoded ) && isset( $decoded['error-codes'] ) && is_array( $decoded['error-codes'] ) )
				? $decoded['error-codes']
				: array();
			if (
				in_array( 'invalid-input-secret', $error_codes, true )
				|| in_array( 'missing-input-secret', $error_codes, true )
			) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'invalid_secret',
					'error_message'   => 'Turnstile secret key is invalid or misconfigured.',
					'transport_error' => false,
					'config_error'    => true,
					'upstream_ok'     => true,
					'http_status'     => $status,
					'endpoint'        => self::VERIFY_URL,
				);
			}

			return array(
				'success'         => false,
				'engine'          => $this->get_id(),
				'error_code'      => 'verification_failed',
				'error_message'   => 'Turnstile verification failed.',
				'transport_error' => false,
				'upstream_ok'     => true,
				'http_status'     => $status,
				'endpoint'        => self::VERIFY_URL,
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_health_endpoints() {
			return array( self::WIDGET_SCRIPT_URL );
		}

		/**
		 * Safe attribute escaping.
		 *
		 * @param string $value Raw value.
		 * @return string
		 */
		private static function esc_attr_safe( $value ) {
			if ( function_exists( 'esc_attr' ) ) {
				return esc_attr( $value );
			}

			return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
		}
	}
}
