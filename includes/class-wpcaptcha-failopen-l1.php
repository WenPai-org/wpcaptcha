<?php
/**
 * Fail-Open L1 local defense layer: honeypot, signed minimum-submit-time token, and WP nonce.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_FailOpen_L1' ) ) {

	class WPCaptcha_FailOpen_L1 {

		const HONEYPOT_FIELD        = 'wpcaptcha_hp';
		const TIMESTAMP_FIELD       = 'wpcaptcha_ts';
		const NONCE_FIELD           = 'wpcaptcha_l1_nonce';
		const NONCE_ACTION          = 'wpcaptcha_l1_guard';
		const SECRET_OPTION         = 'wpcaptcha_l1_signing_secret';
		const MIN_SUBMIT_SECONDS    = 1.2;
		const MAX_TOKEN_AGE_SECONDS = 86400; // 24 hours.
		const MAX_TIMESTAMP_BYTES   = 128;

		/**
		 * Generate a signed timestamp token for minimum submit duration checks.
		 *
		 * @param float|null $now Optional Unix timestamp for deterministic testing.
		 * @return string
		 */
		public function generate_timestamp_token( $now = null ) {
			$ts  = null !== $now ? (float) $now : microtime( true );
			$raw = sprintf( '%.3f', $ts );
			$sig = hash_hmac( 'sha256', $raw, $this->get_signing_key() );

			return $raw . '.' . $sig;
		}

		/**
		 * Per-request counter for unique honeypot field IDs when multiple forms render on one page.
		 *
		 * @var int
		 */
		private static $render_seq = 0;

		/**
		 * Render hidden L1 protection fields (honeypot, signed timestamp, WP nonce).
		 *
		 * @param array $args Optional rendering arguments (e.g. 'now' for tests).
		 * @return string HTML markup.
		 */
		public function render_fields( array $args = array() ) {
			self::$render_seq++;
			$hp_id    = 'wpcaptcha_hp_field_' . self::$render_seq;
			$now      = isset( $args['now'] ) ? (float) $args['now'] : null;
			$ts_token = $this->generate_timestamp_token( $now );
			$nonce    = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';

			$html  = '<div class="wpcaptcha-l1-wrap" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true">';
			$html .= '<label for="' . self::esc_attr_safe( $hp_id ) . '">请保持此项留空</label>';
			$html .= '<input type="text" id="' . self::esc_attr_safe( $hp_id ) . '" name="' . self::HONEYPOT_FIELD . '" value="" tabindex="-1" autocomplete="off" />';
			$html .= '</div>';
			$html .= '<input type="hidden" name="' . self::TIMESTAMP_FIELD . '" value="' . self::esc_attr_safe( $ts_token ) . '" />';

			if ( '' !== $nonce ) {
				$html .= '<input type="hidden" name="' . self::NONCE_FIELD . '" value="' . self::esc_attr_safe( $nonce ) . '" />';
			}

			return $html;
		}

		/**
		 * Verify L1 guard checks and return structured details.
		 *
		 * @param array      $payload Submitted request payload (e.g. $_POST).
		 * @param float|null $now     Optional Unix timestamp for deterministic testing.
		 * @return array
		 */
		public function verify_detailed( array $payload = array(), $now = null ) {
			$current_time = null !== $now ? (float) $now : microtime( true );

			// 1. Honeypot trap: any non-empty or non-scalar value indicates automated bot submission.
			if ( isset( $payload[ self::HONEYPOT_FIELD ] ) ) {
				if ( ! is_scalar( $payload[ self::HONEYPOT_FIELD ] ) || '' !== trim( (string) $payload[ self::HONEYPOT_FIELD ] ) ) {
					return array(
						'passed'               => false,
						'degraded_cached_page' => false,
						'code'                 => 'wpcaptcha_l1_honeypot',
						'message'              => 'Verification failed: automated submission detected.',
					);
				}
			}

			$degraded_cached_page = false;

			// 2. Signed minimum submit duration check (REQUIRED: >= 1.2s, max 24h, no future clock tampering).
			if ( ! isset( $payload[ self::TIMESTAMP_FIELD ] ) ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_missing_timestamp',
					'message'              => 'Verification failed: missing timing token.',
				);
			}

			if ( ! is_scalar( $payload[ self::TIMESTAMP_FIELD ] ) ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_invalid_timestamp',
					'message'              => 'Verification failed: malformed timing token.',
				);
			}

			$raw_input = (string) $payload[ self::TIMESTAMP_FIELD ];
			if ( strlen( $raw_input ) > self::MAX_TIMESTAMP_BYTES ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_invalid_timestamp',
					'message'              => 'Verification failed: malformed timing token.',
				);
			}

			$token = trim( $raw_input );
			if ( '' === $token ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_missing_timestamp',
					'message'              => 'Verification failed: missing timing token.',
				);
			}

			$parts = explode( '.', $token );

			// Format is "<seconds>.<millis>.<hex_sig>" (3 parts).
			if (
				count( $parts ) !== 3
				|| ! ctype_digit( $parts[0] )
				|| ! ctype_digit( $parts[1] )
			) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_invalid_timestamp',
					'message'              => 'Verification failed: malformed timing token.',
				);
			}

			$raw_ts   = $parts[0] . '.' . $parts[1];
			$sig      = $parts[2];
			$expected = hash_hmac( 'sha256', $raw_ts, $this->get_signing_key() );

			if ( ! hash_equals( $expected, $sig ) ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_invalid_signature',
					'message'              => 'Verification failed: invalid timing signature.',
				);
			}

			$elapsed = $current_time - (float) $raw_ts;
			if ( $elapsed < 0.0 ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_future_timestamp',
					'message'              => 'Verification failed: timing token is dated in the future.',
				);
			}

			if ( $elapsed < self::MIN_SUBMIT_SECONDS ) {
				return array(
					'passed'               => false,
					'degraded_cached_page' => false,
					'code'                 => 'wpcaptcha_l1_too_fast',
					'message'              => 'Verification failed: form submitted too quickly.',
				);
			}

			if ( $elapsed > self::MAX_TOKEN_AGE_SECONDS ) {
				// Cached page older than 24h: degrade gracefully without locking out the user.
				$degraded_cached_page = true;
			}

			// 3. WordPress nonce check (REQUIRED unless degraded from validly signed >24h cached page).
			if ( ! $degraded_cached_page && function_exists( 'wp_verify_nonce' ) ) {
				if ( ! isset( $payload[ self::NONCE_FIELD ] ) ) {
					return array(
						'passed'               => false,
						'degraded_cached_page' => false,
						'code'                 => 'wpcaptcha_l1_missing_nonce',
						'message'              => 'Verification failed: missing security nonce.',
					);
				}

				if ( ! is_scalar( $payload[ self::NONCE_FIELD ] ) ) {
					return array(
						'passed'               => false,
						'degraded_cached_page' => false,
						'code'                 => 'wpcaptcha_l1_invalid_nonce',
						'message'              => 'Verification failed: security nonce expired or invalid.',
					);
				}

				$nonce_val = trim( (string) $payload[ self::NONCE_FIELD ] );
				if ( '' === $nonce_val ) {
					return array(
						'passed'               => false,
						'degraded_cached_page' => false,
						'code'                 => 'wpcaptcha_l1_missing_nonce',
						'message'              => 'Verification failed: missing security nonce.',
					);
				}

				if ( ! wp_verify_nonce( $nonce_val, self::NONCE_ACTION ) ) {
					return array(
						'passed'               => false,
						'degraded_cached_page' => false,
						'code'                 => 'wpcaptcha_l1_invalid_nonce',
						'message'              => 'Verification failed: security nonce expired or invalid.',
					);
				}
			}

			return array(
				'passed'               => true,
				'degraded_cached_page' => $degraded_cached_page,
				'code'                 => $degraded_cached_page ? 'wpcaptcha_l1_cached_grace' : 'wpcaptcha_l1_passed',
				'message'              => 'L1 verification passed.',
			);
		}

		/**
		 * Verify L1 guard checks and return true on pass or WP_Error on failure.
		 *
		 * @param array      $payload Submitted request payload.
		 * @param float|null $now     Optional Unix timestamp.
		 * @return true|WP_Error
		 */
		public function verify( array $payload = array(), $now = null ) {
			$result = $this->verify_detailed( $payload, $now );
			if ( ! empty( $result['passed'] ) ) {
				return true;
			}

			$message = self::localize_l1_message( (string) $result['code'] );
			return new WP_Error(
				$result['code'],
				$message,
				array( 'layer' => 'failopen_l1' )
			);
		}

		/**
		 * Map L1 verification error code to calm localized Chinese user-facing copy.
		 *
		 * @param string $code Machine error code.
		 * @return string
		 */
		public static function localize_l1_message( $code ) {
			$code = (string) $code;
			if ( 'wpcaptcha_l1_too_fast' === $code ) {
				$msg = '提交过快，请稍候再试。';
			} elseif ( 'wpcaptcha_l1_honeypot' === $code ) {
				$msg = '系统检测到异常提交，请刷新页面后重试。';
			} else {
				$msg = '验证会话已过期，请刷新页面后重试。';
			}

			return function_exists( '__' ) ? __( $msg, 'wpcaptcha' ) : $msg;
		}

		/**
		 * Derive signing key for L1 timestamp HMAC.
		 *
		 * @return string
		 */
		private function get_signing_key() {
			if ( function_exists( 'wp_salt' ) ) {
				return (string) wp_salt( 'nonce' );
			}
			if ( defined( 'NONCE_KEY' ) && '' !== (string) NONCE_KEY ) {
				return (string) NONCE_KEY;
			}
			if ( function_exists( 'get_option' ) ) {
				$stored = get_option( self::SECRET_OPTION, '' );
				if ( is_string( $stored ) && '' !== $stored ) {
					return $stored;
				}
				$generated = bin2hex( random_bytes( 16 ) );
				if ( function_exists( 'update_option' ) ) {
					update_option( self::SECRET_OPTION, $generated );
				}
				return $generated;
			}

			return 'wpcaptcha-local-l1-fallback-key';
		}

		/**
		 * Safe attribute escaping for WP and standalone CLI contexts.
		 *
		 * @param string $value Raw attribute value.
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
