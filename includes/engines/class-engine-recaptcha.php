<?php
/**
 * Google reCAPTCHA engine using official recaptcha.net mirror by default (never reverse-proxied).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Engine_Recaptcha' ) ) {

	class WPCaptcha_Engine_Recaptcha implements WPCaptcha_Engine_Interface {

		const CN_SCRIPT_URL     = 'https://www.recaptcha.net/recaptcha/api.js';
		const CN_VERIFY_URL     = 'https://www.recaptcha.net/recaptcha/api/siteverify';
		const GLOBAL_SCRIPT_URL = 'https://www.google.com/recaptcha/api.js';
		const GLOBAL_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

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
			return 'recaptcha';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_label() {
			return 'Google reCAPTCHA (recaptcha.net)';
		}

		/**
		 * {@inheritdoc}
		 */
		public function is_configured() {
			$site_key = trim( (string) $this->options->get( 'recaptcha_site_key', '' ) );
			$secret   = trim( (string) $this->options->get( 'recaptcha_secret_key', '' ) );

			return '' !== $site_key && '' !== $secret;
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_token_field_name() {
			return 'g-recaptcha-response';
		}

		/**
		 * Return the active official verification URL (recaptcha.net when CN mirror enabled).
		 *
		 * @return string
		 */
		public function get_verify_url() {
			$use_cn = (bool) $this->options->get( 'recaptcha_use_cn_mirror', true );
			return $use_cn ? self::CN_VERIFY_URL : self::GLOBAL_VERIFY_URL;
		}

		/**
		 * Return the active official script URL (recaptcha.net when CN mirror enabled).
		 *
		 * @return string
		 */
		public function get_script_url() {
			$use_cn = (bool) $this->options->get( 'recaptcha_use_cn_mirror', true );
			return $use_cn ? self::CN_SCRIPT_URL : self::GLOBAL_SCRIPT_URL;
		}

		/**
		 * {@inheritdoc}
		 */
		public function render_widget( array $args = array() ) {
			$site_key    = (string) $this->options->get( 'recaptcha_site_key', '' );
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
			$mode        = (string) $this->options->get( 'recaptcha_mode', 'v3' );
			$action      = class_exists( 'WPCaptcha_Engine_WordYeah' )
				? WPCaptcha_Engine_WordYeah::extract_action( $args )
				: ( isset( $args['action'] ) && is_scalar( $args['action'] ) ? trim( (string) $args['action'] ) : '' );
			$action_attr = '' !== $action ? sprintf( ' data-action="%s"', self::esc_attr_safe( $action ) ) : '';

			return sprintf(
				'<div class="wpcaptcha-widget wpcaptcha-engine-recaptcha g-recaptcha" data-engine="recaptcha" data-sitekey="%s" data-script-url="%s" data-recaptcha-mode="%s" data-timeout-ms="%d" data-fallback-engine="%s"%s></div>',
				self::esc_attr_safe( $site_key ),
				self::esc_attr_safe( $this->get_script_url() ),
				self::esc_attr_safe( $mode ),
				$timeout_ms,
				self::esc_attr_safe( $fallback ),
				$action_attr
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function verify( $token, array $context = array() ) {
			$verify_url = $this->get_verify_url();
			$token      = trim( (string) $token );

			if ( '' === $token ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'missing_token',
					'error_message'   => 'Missing reCAPTCHA response token.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => $verify_url,
				);
			}

			$secret = trim( (string) $this->options->get( 'recaptcha_secret_key', '' ) );
			if ( '' === $secret ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'missing_secret',
					'error_message'   => 'reCAPTCHA secret key is not configured.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => $verify_url,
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
					'endpoint'        => $verify_url,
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
				$verify_url,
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
					'endpoint'        => $verify_url,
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
					'error_message'   => sprintf( 'reCAPTCHA upstream returned HTTP %d.', $status ),
					'transport_error' => true,
					'http_status'     => $status,
					'endpoint'        => $verify_url,
				);
			}

			$raw_body = function_exists( 'wp_remote_retrieve_body' )
				? (string) wp_remote_retrieve_body( $response )
				: '';
			$decoded  = json_decode( $raw_body, true );

			if ( is_array( $decoded ) && ! empty( $decoded['success'] ) ) {
				$min_score = (float) $this->options->get( 'recaptcha_min_score', 0.5 );
				if ( isset( $decoded['score'] ) && (float) $decoded['score'] < $min_score ) {
					return array(
						'success'         => false,
						'engine'          => $this->get_id(),
						'error_code'      => 'low_score',
						'error_message'   => 'reCAPTCHA score below threshold.',
						'transport_error' => false,
						'upstream_ok'     => true,
						'http_status'     => $status,
						'endpoint'        => $verify_url,
					);
				}

				return array(
					'success'         => true,
					'engine'          => $this->get_id(),
					'error_code'      => '',
					'error_message'   => '',
					'transport_error' => false,
					'upstream_ok'     => true,
					'http_status'     => $status,
					'endpoint'        => $verify_url,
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
					'error_message'   => 'reCAPTCHA secret key is invalid or misconfigured.',
					'transport_error' => false,
					'config_error'    => true,
					'upstream_ok'     => true,
					'http_status'     => $status,
					'endpoint'        => $verify_url,
				);
			}

			return array(
				'success'         => false,
				'engine'          => $this->get_id(),
				'error_code'      => 'verification_failed',
				'error_message'   => 'reCAPTCHA verification failed.',
				'transport_error' => false,
				'upstream_ok'     => true,
				'http_status'     => $status,
				'endpoint'        => $verify_url,
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_health_endpoints() {
			return array( $this->get_script_url() );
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
