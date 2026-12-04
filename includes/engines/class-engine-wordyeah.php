<?php
/**
 * WordYeah native captcha engine with dual-endpoint failover (captcha.wenpai.net -> captcha.wuyan.org).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Engine_WordYeah' ) ) {

	class WPCaptcha_Engine_WordYeah implements WPCaptcha_Engine_Interface {

		const DEFAULT_VERIFY_URL          = 'https://captcha.wenpai.net/v1/siteverify';
		const DEFAULT_FALLBACK_VERIFY_URL = 'https://captcha.wuyan.org/v1/siteverify';
		const MAX_TOKEN_BYTES             = 16384;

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
			return 'wordyeah';
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_label() {
			return '无言验证 (WordYeah)';
		}

		/**
		 * {@inheritdoc}
		 */
		public function is_configured() {
			$endpoint = (string) $this->options->get( 'wordyeah_verify_endpoint', self::DEFAULT_VERIFY_URL );
			return '' !== trim( $endpoint );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_token_field_name() {
			return 'wordyeah_token';
		}

		/**
		 * {@inheritdoc}
		 */
		public function render_widget( array $args = array() ) {
			$site_key          = (string) $this->options->get( 'wordyeah_site_key', '' );
			$endpoint          = (string) $this->options->get( 'wordyeah_endpoint', '' );
			$fallback_endpoint = (string) $this->options->get( 'wordyeah_fallback_endpoint', '' );
			$widget_url        = (string) $this->options->get( 'wordyeah_widget_url', '' );
			$timeout_ms        = (int) $this->options->get( 'client_timeout_ms', 3500 );
			$action            = isset( $args['action'] ) ? (string) $args['action'] : 'default';

			return sprintf(
				'<div class="wpcaptcha-widget wpcaptcha-engine-wordyeah" data-engine="wordyeah" data-sitekey="%s" data-endpoint="%s" data-fallback-endpoint="%s" data-widget-url="%s" data-timeout-ms="%d" data-action="%s"></div>',
				self::esc_attr_safe( $site_key ),
				self::esc_attr_safe( $endpoint ),
				self::esc_attr_safe( $fallback_endpoint ),
				self::esc_attr_safe( $widget_url ),
				$timeout_ms,
				self::esc_attr_safe( $action )
			);
		}

		/**
		 * {@inheritdoc}
		 */
		public function verify( $token, array $context = array() ) {
			if ( ! is_scalar( $token ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'invalid_token',
					'error_message'   => 'Invalid WordYeah verification token.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => '',
				);
			}

			$raw_token = (string) $token;
			if ( strlen( $raw_token ) > self::MAX_TOKEN_BYTES ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'token_too_large',
					'error_message'   => 'WordYeah verification token exceeds maximum allowed size.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => '',
				);
			}

			$token = trim( $raw_token );
			if ( '' === $token ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'missing_token',
					'error_message'   => 'Missing WordYeah verification token.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => '',
				);
			}

			$primary_url  = (string) $this->options->get( 'wordyeah_verify_endpoint', self::DEFAULT_VERIFY_URL );
			$fallback_url = (string) $this->options->get( 'wordyeah_fallback_verify_endpoint', self::DEFAULT_FALLBACK_VERIFY_URL );
			$endpoints    = array_values( array_unique( array_filter( array( $primary_url, $fallback_url ) ) ) );

			$last_result = null;
			foreach ( $endpoints as $endpoint ) {
				$result = $this->post_verify( $endpoint, $token, $context );
				if ( ! empty( $result['success'] ) || empty( $result['transport_error'] ) ) {
					return $result;
				}
				$last_result = $result;
			}

			if ( is_array( $last_result ) ) {
				return $last_result;
			}

			return array(
				'success'         => false,
				'engine'          => $this->get_id(),
				'error_code'      => 'upstream_unreachable',
				'error_message'   => 'WordYeah verification endpoints are unreachable.',
				'transport_error' => true,
				'http_status'     => 0,
				'endpoint'        => $primary_url,
			);
		}

		/**
		 * Verify an HMAC-SHA256 signature in constant time.
		 *
		 * @param string $payload_json Raw JSON payload.
		 * @param string $signature    Candidate hex signature.
		 * @param string $secret       Optional secret override.
		 * @return bool
		 */
		public function verify_signature( $payload_json, $signature, $secret = '' ) {
			if ( ! is_scalar( $payload_json ) || ! is_scalar( $signature ) ) {
				return false;
			}

			$secret = '' !== (string) $secret
				? (string) $secret
				: (string) $this->options->get( 'wordyeah_secret_key', '' );
			$sig    = trim( (string) $signature );

			if ( '' === $secret || '' === $sig ) {
				return false;
			}

			$expected = hash_hmac( 'sha256', (string) $payload_json, $secret );
			return hash_equals( $expected, $sig );
		}

		/**
		 * {@inheritdoc}
		 */
		public function get_health_endpoints() {
			$urls = array(
				(string) $this->options->get( 'wordyeah_endpoint', '' ),
				(string) $this->options->get( 'wordyeah_fallback_endpoint', '' ),
			);

			return array_values( array_unique( array_filter( $urls ) ) );
		}

		/**
		 * Strip invalid UTF-8 bytes and ASCII control characters from a header value.
		 *
		 * @param string $value Raw header value.
		 * @return string
		 */
		public static function sanitize_header_value( $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}

			$str = (string) $value;
			if ( '' === $str ) {
				return '';
			}

			if ( 1 !== preg_match( '//u', $str ) ) {
				if ( function_exists( 'iconv' ) ) {
					$clean = @iconv( 'UTF-8', 'UTF-8//IGNORE', $str );
					$str   = false !== $clean ? $clean : '';
				} elseif ( function_exists( 'wp_check_invalid_utf8' ) ) {
					$str = (string) wp_check_invalid_utf8( $str, true );
				} else {
					$str = preg_replace( '/[^\x20-\x7E]/', '', $str );
					$str = is_string( $str ) ? $str : '';
				}
			}

			$str = preg_replace( '/[\x00-\x1F\x7F]+/', '', $str );
			return is_string( $str ) ? trim( $str ) : '';
		}

		/**
		 * Perform a single HTTP POST verification with HMAC signature and 3s timeout.
		 *
		 * @param string $endpoint Verify URL.
		 * @param string $token    Client token.
		 * @param array  $context  Optional context.
		 * @return array
		 */
		private function post_verify( $endpoint, $token, array $context ) {
			$timeout  = (int) $this->options->get( 'server_timeout_sec', 3 );
			$site_key = (string) $this->options->get( 'wordyeah_site_key', '' );
			$secret   = (string) $this->options->get( 'wordyeah_secret_key', '' );
			$action   = isset( $context['action'] ) ? self::sanitize_header_value( $context['action'] ) : 'default';
			if ( '' === $action ) {
				$action = 'default';
			}

			$payload = array(
				'token'    => $token,
				'site_key' => $site_key,
				'secret'   => $secret,
				'action'   => $action,
			);
			$body_json = json_encode( $payload );
			if ( ! is_string( $body_json ) || '' === $body_json ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'invalid_token_encoding',
					'error_message'   => 'WordYeah verification token contains invalid UTF-8 encoding.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => '',
				);
			}

			$signature = '' !== $secret ? hash_hmac( 'sha256', $body_json, $secret ) : '';
			$headers   = array(
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			);
			if ( '' !== $signature ) {
				$headers['X-WordYeah-Signature'] = $signature;
			}
			$headers = self::sanitize_headers( $headers );

			if ( ! function_exists( 'wp_remote_post' ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'http_client_missing',
					'error_message'   => 'WordPress HTTP API is unavailable.',
					'transport_error' => true,
					'http_status'     => 0,
					'endpoint'        => $endpoint,
				);
			}

			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => max( 1, $timeout ),
					'headers' => $headers,
					'body'    => $body_json,
				)
			);

			$sensitive = array( $secret, $signature );

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'upstream_timeout',
					'error_message'   => self::redact_secrets( $response->get_error_message(), $sensitive ),
					'transport_error' => true,
					'http_status'     => 0,
					'endpoint'        => $endpoint,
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
					'error_message'   => sprintf( 'WordYeah upstream returned HTTP %d.', $status ),
					'transport_error' => true,
					'http_status'     => $status,
					'endpoint'        => $endpoint,
				);
			}

			$raw_body = function_exists( 'wp_remote_retrieve_body' )
				? (string) wp_remote_retrieve_body( $response )
				: '';

			if ( '' !== $secret ) {
				$resp_sig = self::extract_response_signature( $response );
				if ( '' !== $resp_sig && ! $this->verify_signature( $raw_body, $resp_sig, $secret ) ) {
					return array(
						'success'         => false,
						'engine'          => $this->get_id(),
						'error_code'      => 'invalid_response_signature',
						'error_message'   => 'WordYeah upstream response signature is invalid.',
						'transport_error' => false,
						'http_status'     => $status,
						'endpoint'        => $endpoint,
					);
				}
			}

			$decoded = json_decode( $raw_body, true );

			if ( is_array( $decoded ) && ( ! empty( $decoded['success'] ) || ! empty( $decoded['verified'] ) ) ) {
				return array(
					'success'         => true,
					'engine'          => $this->get_id(),
					'error_code'      => '',
					'error_message'   => '',
					'transport_error' => false,
					'http_status'     => $status,
					'endpoint'        => $endpoint,
				);
			}

			$err_msg = is_array( $decoded ) && ! empty( $decoded['error'] )
				? self::redact_secrets( (string) $decoded['error'], $sensitive )
				: 'WordYeah token verification failed.';

			return array(
				'success'         => false,
				'engine'          => $this->get_id(),
				'error_code'      => 'verification_failed',
				'error_message'   => $err_msg,
				'transport_error' => false,
				'http_status'     => $status,
				'endpoint'        => $endpoint,
			);
		}

		/**
		 * Sanitize an associative array of HTTP headers.
		 *
		 * @param array $headers Raw headers.
		 * @return array
		 */
		private static function sanitize_headers( array $headers ) {
			$clean = array();
			foreach ( $headers as $name => $value ) {
				$safe_name = preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $name );
				if ( ! is_string( $safe_name ) || '' === $safe_name ) {
					continue;
				}
				$clean[ $safe_name ] = self::sanitize_header_value( $value );
			}

			return $clean;
		}

		/**
		 * Extract optional X-WordYeah-Signature header from an HTTP response.
		 *
		 * @param mixed $response WP HTTP response array.
		 * @return string
		 */
		private static function extract_response_signature( $response ) {
			if ( function_exists( 'wp_remote_retrieve_header' ) ) {
				$sig = wp_remote_retrieve_header( $response, 'x-wordyeah-signature' );
				if ( is_string( $sig ) && '' !== trim( $sig ) ) {
					return self::sanitize_header_value( $sig );
				}
			}

			if ( is_array( $response ) && isset( $response['headers'] ) && is_array( $response['headers'] ) ) {
				foreach ( $response['headers'] as $key => $val ) {
					if ( 'x-wordyeah-signature' === strtolower( (string) $key ) && is_scalar( $val ) ) {
						return self::sanitize_header_value( $val );
					}
				}
			}

			return '';
		}

		/**
		 * Redact sensitive strings from error messages before surfacing them.
		 *
		 * @param string $message Raw error message.
		 * @param array  $secrets Sensitive values to scrub.
		 * @return string
		 */
		private static function redact_secrets( $message, array $secrets ) {
			$clean = (string) $message;
			foreach ( $secrets as $secret ) {
				$secret = (string) $secret;
				if ( '' !== $secret && strlen( $secret ) >= 4 ) {
					$clean = str_replace( $secret, '[REDACTED]', $clean );
				}
			}

			return $clean;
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
