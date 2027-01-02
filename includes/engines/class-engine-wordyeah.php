<?php
/**
 * WordYeah native captcha engine with dual-endpoint failover (captcha.wenpai.net -> captcha.wuyan.org)
 * and AI Agent authentication passthrough (X-WordYeah-Agent-Pass / RFC 9421).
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
		const MAX_SIGNATURE_AGENT_BYTES   = 2048;
		const MAX_ACTION_LENGTH           = 64;
		const AGENT_PASSPORT_PREFIX       = 'wy_ap_v1.';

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
			return '无言验证';
		}

		/**
		 * {@inheritdoc}
		 */
		public function is_configured() {
			$endpoint = trim( (string) $this->options->get( 'wordyeah_verify_endpoint', self::DEFAULT_VERIFY_URL ) );
			$site_key = trim( (string) $this->options->get( 'wordyeah_site_key', '' ) );
			$secret   = trim( (string) $this->options->get( 'wordyeah_secret_key', '' ) );

			return '' !== $endpoint && '' !== $site_key && '' !== $secret;
		}

		/**
		 * Return the local bundled wordyeah-challenge.min.js URL if present on disk, or empty string otherwise.
		 *
		 * @return string
		 */
		public static function get_local_widget_url() {
			$plugin_dir = defined( 'WPCAPTCHA_DIR' ) ? rtrim( WPCAPTCHA_DIR, '/\\' ) . '/' : dirname( dirname( __DIR__ ) ) . '/';
			$rel_path   = 'assets/js/wordyeah-challenge.min.js';
			if ( ! file_exists( $plugin_dir . $rel_path ) ) {
				return '';
			}

			$base_url = '';
			if ( defined( 'WPCAPTCHA_URL' ) && '' !== (string) WPCAPTCHA_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_URL, '/' ) . '/';
			} elseif ( defined( 'WPCAPTCHA_PLUGIN_URL' ) && '' !== (string) WPCAPTCHA_PLUGIN_URL ) {
				$base_url = rtrim( (string) WPCAPTCHA_PLUGIN_URL, '/' ) . '/';
			} elseif ( function_exists( 'plugins_url' ) ) {
				$base_url = rtrim( plugins_url( '../../', __FILE__ ), '/' ) . '/';
			}

			return '' !== $base_url ? $base_url . $rel_path : '';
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
			$site_key            = (string) $this->options->get( 'wordyeah_site_key', '' );
			$endpoint            = (string) $this->options->get( 'wordyeah_endpoint', 'https://captcha.wenpai.net/v1/public/challenge/issue' );
			$fallback_endpoint   = (string) $this->options->get( 'wordyeah_fallback_endpoint', 'https://captcha.wuyan.org/v1/public/challenge/issue' );
			$widget_url          = (string) $this->options->get( 'wordyeah_widget_url', 'https://captcha.wenpai.net/v1/public/widget.js' );
			$fallback_widget_url = (string) $this->options->get( 'wordyeah_fallback_widget_url', 'https://captcha.wuyan.org/v1/public/widget.js' );
			$local_widget_url    = self::get_local_widget_url();
			$timeout_ms          = (int) $this->options->get( 'client_timeout_ms', 3500 );
			$action              = self::extract_action( $args );
			$action_attr         = '' !== $action ? sprintf( ' data-action="%s"', self::esc_attr_safe( $action ) ) : '';
			$local_attr          = '' !== $local_widget_url ? sprintf( ' data-local-widget-url="%s"', self::esc_attr_safe( $local_widget_url ) ) : '';
			$wl_attr             = ! empty( $args['whitelabel'] ) ? ' data-whitelabel="true"' : '';
			$brand_val           = isset( $args['brand'] ) && is_scalar( $args['brand'] ) ? trim( (string) $args['brand'] ) : '';
			$brand_attr          = '' !== $brand_val ? sprintf( ' data-brand="%s"', self::esc_attr_safe( $brand_val ) ) : '';

			return sprintf(
				'<div class="wpcaptcha-widget wpcaptcha-engine-wordyeah" data-engine="wordyeah" data-sitekey="%s" data-endpoint="%s" data-fallback-endpoint="%s" data-widget-url="%s" data-fallback-widget-url="%s"%s data-timeout-ms="%d"%s%s%s></div>',
				self::esc_attr_safe( $site_key ),
				self::esc_attr_safe( $endpoint ),
				self::esc_attr_safe( $fallback_endpoint ),
				self::esc_attr_safe( $widget_url ),
				self::esc_attr_safe( $fallback_widget_url ),
				$local_attr,
				$timeout_ms,
				$action_attr,
				$wl_attr,
				$brand_attr
			);
		}

		/**
		 * Sanitize a semantic action identifier (retains [a-zA-Z0-9._:-], max 64 chars).
		 *
		 * @param mixed $value Raw action string.
		 * @return string
		 */
		public static function sanitize_action( $value ) {
			if ( ! is_scalar( $value ) ) {
				return '';
			}

			$clean = preg_replace( '/[^a-zA-Z0-9._:-]/', '', trim( (string) $value ) );
			if ( ! is_string( $clean ) || '' === $clean ) {
				return '';
			}

			return substr( $clean, 0, self::MAX_ACTION_LENGTH );
		}

		/**
		 * Extract normalized semantic action from context (prefers action over scene).
		 *
		 * @param array $context Rendering or verification context.
		 * @return string
		 */
		public static function extract_action( array $context = array() ) {
			foreach ( array( 'action', 'scene' ) as $key ) {
				if ( isset( $context[ $key ] ) && is_scalar( $context[ $key ] ) ) {
					$sanitized = self::sanitize_action( $context[ $key ] );
					if ( '' !== $sanitized ) {
						return $sanitized;
					}
				}
			}

			return '';
		}

		/**
		 * Sanitize and bound RFC 9421 federated Signature-Agent header value.
		 *
		 * @param mixed $value Raw header value.
		 * @return string
		 */
		public static function sanitize_signature_agent( $value ) {
			$clean = self::sanitize_header_value( $value );
			if ( '' === $clean ) {
				return '';
			}

			if ( strlen( $clean ) > self::MAX_SIGNATURE_AGENT_BYTES ) {
				$clean = trim( substr( $clean, 0, self::MAX_SIGNATURE_AGENT_BYTES ) );
			}

			return $clean;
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

			$agent_headers = self::extract_agent_headers( $context );
			if ( ! empty( $agent_headers['oversized'] ) ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'token_too_large',
					'error_message'   => 'WordYeah agent authentication header exceeds maximum allowed size.',
					'transport_error' => false,
					'http_status'     => 0,
					'endpoint'        => '',
				);
			}

			$token = trim( $raw_token );
			if ( '' === $token && empty( $agent_headers['has_agent_auth'] ) ) {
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
				$result = $this->post_verify( $endpoint, $token, $context, $agent_headers );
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
		 * Check whether incoming context or server environment carries AI agent credentials.
		 *
		 * @param array $context Verification context.
		 * @return bool
		 */
		public static function has_agent_credentials( array $context = array() ) {
			$extracted = self::extract_agent_headers( $context );
			return ! empty( $extracted['has_agent_auth'] ) && empty( $extracted['oversized'] );
		}

		/**
		 * Extract AI agent authentication headers from $context['headers'] or $_SERVER.
		 * Never logs raw passport tokens or signatures.
		 *
		 * @param array $context Verification context.
		 * @return array
		 */
		public static function extract_agent_headers( array $context = array() ) {
			$raw_pass      = null;
			$raw_sig_input = null;
			$raw_sig       = null;
			$raw_sig_agent = null;

			if ( isset( $context['headers'] ) && is_array( $context['headers'] ) ) {
				foreach ( $context['headers'] as $key => $val ) {
					if ( ! is_scalar( $val ) ) {
						continue;
					}
					$norm = strtolower( str_replace( '_', '-', trim( (string) $key ) ) );
					if ( 0 === strpos( $norm, 'http-' ) ) {
						$norm = substr( $norm, 5 );
					}
					if ( 'x-wordyeah-agent-pass' === $norm ) {
						$raw_pass = (string) $val;
					} elseif ( 'signature-input' === $norm ) {
						$raw_sig_input = (string) $val;
					} elseif ( 'signature' === $norm ) {
						$raw_sig = (string) $val;
					} elseif ( 'signature-agent' === $norm ) {
						$raw_sig_agent = (string) $val;
					}
				}
			}

			$server = isset( $_SERVER ) && is_array( $_SERVER ) ? $_SERVER : array();
			if ( null === $raw_pass && isset( $server['HTTP_X_WORDYEAH_AGENT_PASS'] ) && is_scalar( $server['HTTP_X_WORDYEAH_AGENT_PASS'] ) ) {
				$raw_pass = (string) $server['HTTP_X_WORDYEAH_AGENT_PASS'];
			}
			if ( null === $raw_sig_input && isset( $server['HTTP_SIGNATURE_INPUT'] ) && is_scalar( $server['HTTP_SIGNATURE_INPUT'] ) ) {
				$raw_sig_input = (string) $server['HTTP_SIGNATURE_INPUT'];
			}
			if ( null === $raw_sig && isset( $server['HTTP_SIGNATURE'] ) && is_scalar( $server['HTTP_SIGNATURE'] ) ) {
				$raw_sig = (string) $server['HTTP_SIGNATURE'];
			}
			if ( null === $raw_sig_agent && isset( $server['HTTP_SIGNATURE_AGENT'] ) && is_scalar( $server['HTTP_SIGNATURE_AGENT'] ) ) {
				$raw_sig_agent = (string) $server['HTTP_SIGNATURE_AGENT'];
			}

			$oversized = ( null !== $raw_pass && strlen( $raw_pass ) > self::MAX_TOKEN_BYTES )
				|| ( null !== $raw_sig_input && strlen( $raw_sig_input ) > self::MAX_TOKEN_BYTES )
				|| ( null !== $raw_sig && strlen( $raw_sig ) > self::MAX_TOKEN_BYTES )
				|| ( null !== $raw_sig_agent && strlen( $raw_sig_agent ) > self::MAX_TOKEN_BYTES );

			$agent_pass = null !== $raw_pass && ! $oversized ? self::sanitize_header_value( $raw_pass ) : '';
			$sig_input  = null !== $raw_sig_input && ! $oversized ? self::sanitize_header_value( $raw_sig_input ) : '';
			$sig        = null !== $raw_sig && ! $oversized ? self::sanitize_header_value( $raw_sig ) : '';
			$sig_agent  = null !== $raw_sig_agent && ! $oversized ? self::sanitize_signature_agent( $raw_sig_agent ) : '';

			$has_passport = '' !== $agent_pass && 0 === strpos( $agent_pass, self::AGENT_PASSPORT_PREFIX );
			$has_rfc9421  = '' !== $sig_input && '' !== $sig;

			return array(
				'agent_pass'      => $agent_pass,
				'signature_input' => $sig_input,
				'signature'       => $sig,
				'signature_agent' => $sig_agent,
				'has_passport'    => $has_passport,
				'has_rfc9421'     => $has_rfc9421,
				'has_agent_auth'  => ( $has_passport || $has_rfc9421 ),
				'oversized'       => $oversized,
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
		 * Perform a single HTTP POST verification with HMAC signature, agent header passthrough, and 3s timeout.
		 *
		 * @param string $endpoint      Verify URL.
		 * @param string $token         Client token.
		 * @param array  $context       Optional context.
		 * @param array  $agent_headers Extracted agent authentication headers.
		 * @return array
		 */
		private function post_verify( $endpoint, $token, array $context, array $agent_headers = array() ) {
			$timeout         = (int) $this->options->get( 'server_timeout_sec', 3 );
			$site_key        = (string) $this->options->get( 'wordyeah_site_key', '' );
			$secret          = (string) $this->options->get( 'wordyeah_secret_key', '' );
			$provider        = self::sanitize_header_value( (string) $this->options->get( 'wordyeah_provider', '' ) );
			$expected_action = self::extract_action( $context );

			$payload = array(
				'token'    => $token,
				'site_key' => $site_key,
				'sitekey'  => $site_key,
				'secret'   => $secret,
			);
			if ( '' !== $expected_action ) {
				$payload['expected_action'] = $expected_action;
				$payload['action']          = $expected_action;
			}
			if ( '' !== $provider ) {
				$payload['provider'] = $provider;
			}
			if ( ! empty( $context['remote_ip'] ) && is_string( $context['remote_ip'] ) ) {
				$payload['remoteip'] = $context['remote_ip'];
			}
			$body_json = json_encode( $payload );
			if ( ! is_string( $body_json ) || '' === $body_json ) {
				return array(
					'success'         => false,
					'engine'          => $this->get_id(),
					'error_code'      => 'invalid_token_encoding',
					'error_message'   => 'WordYeah verification token contains invalid UTF-8 encoding.',
					'transport_error' => false,
					'upstream_ok'     => false,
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
			if ( ! empty( $agent_headers['has_passport'] ) ) {
				$headers['X-WordYeah-Agent-Pass'] = (string) $agent_headers['agent_pass'];
			}
			if ( ! empty( $agent_headers['has_rfc9421'] ) ) {
				$headers['Signature-Input'] = (string) $agent_headers['signature_input'];
				$headers['Signature']       = (string) $agent_headers['signature'];
				if ( ! empty( $agent_headers['signature_agent'] ) ) {
					$headers['Signature-Agent'] = (string) $agent_headers['signature_agent'];
				}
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

			// wenpai-lint-disable-next-line no-sync-http-on-render -- Server-side POST token verification, not an admin GET render path.
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => max( 1, $timeout ),
					'headers' => $headers,
					'body'    => $body_json,
				)
			);

			$sensitive = array(
				$secret,
				$signature,
				isset( $agent_headers['agent_pass'] ) ? (string) $agent_headers['agent_pass'] : '',
				isset( $agent_headers['signature'] ) ? (string) $agent_headers['signature'] : '',
			);
			if ( 0 === strpos( $token, self::AGENT_PASSPORT_PREFIX ) ) {
				$sensitive[] = $token;
			}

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
						'upstream_ok'     => true,
						'http_status'     => $status,
						'endpoint'        => $endpoint,
					);
				}
			}

			$decoded  = json_decode( $raw_body, true );
			$verified = is_array( $decoded ) && ( ! empty( $decoded['success'] ) || ! empty( $decoded['verified'] ) );
			$meta     = self::parse_v060_fields( $decoded, $verified );

			if ( $verified ) {
				return array(
					'success'         => true,
					'engine'          => $this->get_id(),
					'error_code'      => '',
					'error_message'   => '',
					'transport_error' => false,
					'upstream_ok'     => true,
					'http_status'     => $status,
					'endpoint'        => $endpoint,
					'principal_type'  => $meta['principal_type'],
					'agent_id'        => $meta['agent_id'],
					'auth_method'     => $meta['auth_method'],
					'solve_anomaly'   => $meta['solve_anomaly'],
				);
			}

			$err_msg = 'WordYeah token verification failed.';
			if ( is_array( $decoded ) && ! empty( $decoded['error'] ) && is_scalar( $decoded['error'] ) ) {
				$err_msg = self::redact_secrets( (string) $decoded['error'], $sensitive );
			} elseif ( is_array( $decoded ) && ! empty( $decoded['reason'] ) && is_scalar( $decoded['reason'] ) ) {
				$err_msg = self::redact_secrets( (string) $decoded['reason'], $sensitive );
			}

			$is_config_error = in_array( $status, array( 401, 403 ), true ) && empty( $agent_headers['has_agent_auth'] );

			return array(
				'success'         => false,
				'engine'          => $this->get_id(),
				'error_code'      => $is_config_error ? 'invalid_secret' : 'verification_failed',
				'error_message'   => $err_msg,
				'transport_error' => false,
				'config_error'    => $is_config_error,
				'upstream_ok'     => true,
				'http_status'     => $status,
				'endpoint'        => $endpoint,
				'principal_type'  => $meta['principal_type'],
				'agent_id'        => $meta['agent_id'],
				'auth_method'     => $meta['auth_method'],
				'solve_anomaly'   => $meta['solve_anomaly'],
			);
		}

		/**
		 * Parse additive WordYeah v0.6.0 verification fields safely.
		 *
		 * @param mixed $decoded  Decoded JSON array from /v1/siteverify.
		 * @param bool  $verified Whether verification succeeded.
		 * @return array
		 */
		private static function parse_v060_fields( $decoded, $verified ) {
			$allowed_principals = array( 'human', 'verified_agent', 'unknown_bot' );
			$principal_type     = $verified ? 'human' : 'unknown_bot';

			if ( is_array( $decoded ) && isset( $decoded['principal_type'] ) && is_scalar( $decoded['principal_type'] ) ) {
				$candidate = trim( (string) $decoded['principal_type'] );
				if ( in_array( $candidate, $allowed_principals, true ) ) {
					$principal_type = $candidate;
				}
			}

			$agent_id = '';
			if ( 'human' !== $principal_type && is_array( $decoded ) && isset( $decoded['agent_id'] ) && is_scalar( $decoded['agent_id'] ) ) {
				$agent_id = self::sanitize_header_value( (string) $decoded['agent_id'] );
			}

			$auth_method = '';
			if ( is_array( $decoded ) ) {
				foreach ( array( 'auth_method', 'provider', 'version' ) as $field ) {
					if ( isset( $decoded[ $field ] ) && is_scalar( $decoded[ $field ] ) && '' !== trim( (string) $decoded[ $field ] ) ) {
						$auth_method = self::sanitize_header_value( (string) $decoded[ $field ] );
						break;
					}
				}
			}

			$solve_anomaly = is_array( $decoded ) && ! empty( $decoded['solve_anomaly'] );

			return array(
				'principal_type' => $principal_type,
				'agent_id'       => $agent_id,
				'auth_method'    => $auth_method,
				'solve_anomaly'  => (bool) $solve_anomaly,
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
