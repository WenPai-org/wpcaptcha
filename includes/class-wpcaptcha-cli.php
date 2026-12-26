<?php
/**
 * WP-CLI commands for WPCaptcha: setup, status, doctor, and reset-circuit.
 * Never prints raw secrets or PII.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_CLI' ) ) {

	class WPCaptcha_CLI {

		const CN_NODE_BASE_URL     = 'https://captcha.wenpai.net';
		const GLOBAL_NODE_BASE_URL = 'https://captcha.wuyan.org';

		/**
		 * Allowed PoW challenge providers for WordYeah setup.
		 *
		 * @var array
		 */
		private static $allowed_providers = array(
			'altcha-sha256-v1',
			'cap-sha256-v1',
			'wordyeah-pow-v2',
		);

		/**
		 * Allowed protected form target slugs.
		 *
		 * @var array
		 */
		private static $allowed_forms = array(
			'login',
			'register',
			'lostpassword',
			'comment',
			'woocommerce',
			'cf7',
			'wpforms',
			'elementor',
		);

		/**
		 * Register WP-CLI command group when running under WP-CLI.
		 *
		 * @return void
		 */
		public static function register() {
			if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
				WP_CLI::add_command( 'wpcaptcha', __CLASS__ );
			}
		}

		/**
		 * Configure WordYeah primary captcha engine with automatic dual-node failover in one command.
		 *
		 * ## OPTIONS
		 *
		 * --sitekey=<pk>
		 * : WordYeah public sitekey (required).
		 *
		 * --secret=<sk>
		 * : WordYeah server secret key (required, masked in all outputs).
		 *
		 * [--node=<node>]
		 * : Preferred primary edge node (cn or global). Default: cn.
		 *
		 * [--provider=<provider>]
		 * : PoW challenge provider (altcha-sha256-v1, cap-sha256-v1, or wordyeah-pow-v2). Default: wordyeah-pow-v2.
		 *
		 * [--forms=<csv>]
		 * : Comma-separated form slugs (e.g. login,register,comment,woocommerce,cf7,wpforms,elementor).
		 *
		 * [--format=<format>]
		 * : Output format (table or json). Default: table.
		 *
		 * @param array $args       Positional args.
		 * @param array $assoc_args Flag args.
		 * @return array
		 */
		public function setup( $args = array(), $assoc_args = array() ) {
			$params = is_array( $assoc_args ) ? $assoc_args : array();
			$report = self::run_setup( $params );
			$format = isset( $params['format'] ) ? strtolower( trim( (string) $params['format'] ) ) : 'table';

			if ( empty( $report['ok'] ) ) {
				if ( 'json' === $format ) {
					self::cli_line( json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				}
				if ( class_exists( 'WP_CLI' ) && method_exists( 'WP_CLI', 'error' ) ) {
					WP_CLI::error( $report['error_message'] );
				}
				return $report;
			}

			if ( 'json' === $format ) {
				self::cli_line( json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				return $report;
			}

			self::cli_line( 'WPCaptcha WordYeah Setup' );
			self::cli_line( '  Primary Engine    : ' . $report['primary_engine'] );
			self::cli_line( '  Node              : ' . $report['node'] );
			self::cli_line( '  Provider          : ' . $report['provider'] );
			self::cli_line( '  Sitekey           : ' . $report['sitekey'] );
			self::cli_line( '  Secret (masked)   : ' . $report['masked_secret'] );
			self::cli_line( '  Issue Endpoint    : ' . $report['wordyeah_issue_endpoint'] );
			self::cli_line( '  Verify Endpoint   : ' . $report['wordyeah_verify_endpoint'] );
			self::cli_line( '  Fallback Verify   : ' . $report['wordyeah_fallback_verify_endpoint'] );
			self::cli_line( '  Widget URL        : ' . $report['wordyeah_widget_url'] );
			self::cli_line( '  Enabled Forms     : ' . implode( ', ', $report['enabled_forms'] ) );

			if ( class_exists( 'WP_CLI' ) && method_exists( 'WP_CLI', 'success' ) ) {
				WP_CLI::success( 'WordYeah primary engine configured.' );
			}

			return $report;
		}

		/**
		 * Display current WPCaptcha engine, circuit breaker, L1 guard, and redacted config status.
		 *
		 * ## OPTIONS
		 *
		 * [--format=<format>]
		 * : Output format (table or json). Default: table.
		 *
		 * @param array $args       Positional args.
		 * @param array $assoc_args Flag args.
		 * @return void
		 */
		public function status( $args = array(), $assoc_args = array() ) {
			$report = self::build_status_report();
			$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

			if ( 'json' === $format ) {
				self::cli_line( json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				return;
			}

			self::cli_line( 'WPCaptcha Status (v' . $report['version'] . ')' );
			self::cli_line( '  Primary Engine   : ' . $report['primary_engine'] );
			self::cli_line( '  Fallback Engine  : ' . $report['fallback_engine'] );
			self::cli_line( '  Fail-Open L1     : ' . ( $report['fail_open_l1'] ? 'enabled' : 'disabled' ) );
			self::cli_line( '  Server Timeout   : ' . $report['server_timeout_sec'] . 's' );
			self::cli_line( '  Client Timeout   : ' . $report['client_timeout_ms'] . 'ms' );
			self::cli_line( '  Secrets (masked) : ' . json_encode( $report['masked_secrets'] ) );

			foreach ( $report['circuit_breaker'] as $engine_id => $cb ) {
				self::cli_line(
					sprintf(
						'  Circuit [%s] : %s (failures=%d, cooldown=%ds)',
						$engine_id,
						$cb['state'],
						(int) $cb['consecutive_failures'],
						(int) $cb['cooldown_remaining_s']
					)
				);
			}
		}

		/**
		 * Run diagnostic checks on configured engine, endpoint reachability, circuit state, and L1 guard.
		 *
		 * ## OPTIONS
		 *
		 * [--skip-network]
		 * : Skip live HTTP endpoint reachability probes.
		 *
		 * [--format=<format>]
		 * : Output format (table or json). Default: table.
		 *
		 * @param array $args       Positional args.
		 * @param array $assoc_args Flag args.
		 * @return void
		 */
		public function doctor( $args = array(), $assoc_args = array() ) {
			$check_network = empty( $assoc_args['skip-network'] );
			$report        = self::run_doctor( $check_network );
			$format        = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

			if ( 'json' === $format ) {
				self::cli_line( json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
				return;
			}

			self::cli_line( 'WPCaptcha Doctor Summary: ' . strtoupper( $report['overall'] ) );
			foreach ( $report['checks'] as $check ) {
				self::cli_line( sprintf( '  [%s] %s: %s', strtoupper( $check['status'] ), $check['name'], $check['detail'] ) );
			}
		}

		/**
		 * Reset circuit breaker state for one or all engines.
		 *
		 * ## OPTIONS
		 *
		 * [--engine=<engine>]
		 * : Specific engine to reset (wordyeah, turnstile, recaptcha). Omit to reset all.
		 *
		 * @subcommand reset-circuit
		 * @param array $args       Positional args.
		 * @param array $assoc_args Flag args.
		 * @return void
		 */
		public function reset_circuit( $args = array(), $assoc_args = array() ) {
			$engine = isset( $assoc_args['engine'] ) ? trim( (string) $assoc_args['engine'] ) : '';
			$reset  = self::reset_circuit_breakers( $engine );

			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::success( 'Reset circuit breaker for: ' . implode( ', ', $reset ) );
			}
		}

		/**
		 * Validate parameters, configure WordYeah dual-node options via WPCaptcha_Options,
		 * and return a clean report with masked secret only (never raw secret).
		 *
		 * @param array $params Setup parameters (sitekey, secret, node, provider, forms).
		 * @return array
		 */
		public static function run_setup( array $params ) {
			$raw_sitekey = array_key_exists( 'sitekey', $params )
				? $params['sitekey']
				: ( array_key_exists( 'site_key', $params ) ? $params['site_key'] : '' );

			if ( ! is_scalar( $raw_sitekey ) || '' === trim( (string) $raw_sitekey ) ) {
				return self::setup_error( 'missing_sitekey', 'Missing required --sitekey parameter.' );
			}

			$sitekey       = trim( (string) $raw_sitekey );
			$sitekey_lower = strtolower( $sitekey );
			foreach ( array( 'wy_sk_', 'sk_', 'wy_secret_', 'secret_' ) as $forbidden_prefix ) {
				if ( 0 === strpos( $sitekey_lower, $forbidden_prefix ) ) {
					return self::setup_error( 'invalid_sitekey', 'Invalid sitekey: secret key prefix detected in --sitekey.' );
				}
			}

			if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9._\-]{2,127}$/', $sitekey ) ) {
				return self::setup_error(
					'invalid_sitekey',
					'Invalid --sitekey format: expected 3-128 safe ASCII characters ([A-Za-z0-9._-]).'
				);
			}

			$raw_secret = array_key_exists( 'secret', $params )
				? $params['secret']
				: ( array_key_exists( 'secret_key', $params ) ? $params['secret_key'] : '' );

			if ( ! is_scalar( $raw_secret ) || '' === trim( (string) $raw_secret ) ) {
				return self::setup_error( 'missing_secret', 'Missing required --secret parameter.' );
			}

			$secret = trim( (string) $raw_secret );
			if ( 1 !== preg_match( '/^[\x21-\x7E]{6,256}$/', $secret ) ) {
				return self::setup_error(
					'invalid_secret',
					'Invalid --secret format: expected 6-256 printable non-whitespace ASCII characters.'
				);
			}

			$node = 'cn';
			if ( isset( $params['node'] ) && '' !== trim( (string) ( is_scalar( $params['node'] ) ? $params['node'] : '' ) ) ) {
				if ( ! is_scalar( $params['node'] ) ) {
					return self::setup_error( 'invalid_node', 'Invalid --node value: expected cn or global.' );
				}
				$node = strtolower( trim( (string) $params['node'] ) );
			} elseif ( isset( $params['node'] ) && ! is_scalar( $params['node'] ) ) {
				return self::setup_error( 'invalid_node', 'Invalid --node value: expected cn or global.' );
			}
			if ( ! in_array( $node, array( 'cn', 'global' ), true ) ) {
				return self::setup_error( 'invalid_node', 'Invalid --node value: expected cn or global.' );
			}

			$provider = 'wordyeah-pow-v2';
			if ( isset( $params['provider'] ) && '' !== trim( (string) ( is_scalar( $params['provider'] ) ? $params['provider'] : '' ) ) ) {
				if ( ! is_scalar( $params['provider'] ) ) {
					return self::setup_error( 'invalid_provider', 'Invalid --provider value.' );
				}
				$provider = strtolower( trim( (string) $params['provider'] ) );
			} elseif ( isset( $params['provider'] ) && ! is_scalar( $params['provider'] ) ) {
				return self::setup_error( 'invalid_provider', 'Invalid --provider value.' );
			}
			if ( ! in_array( $provider, self::$allowed_providers, true ) ) {
				return self::setup_error(
					'invalid_provider',
					'Invalid --provider value: expected altcha-sha256-v1, cap-sha256-v1, or wordyeah-pow-v2.'
				);
			}

			$parsed_forms = null;
			if ( array_key_exists( 'forms', $params ) && null !== $params['forms'] ) {
				$forms_res = self::parse_forms_param( $params['forms'] );
				if ( ! $forms_res['ok'] ) {
					return self::setup_error( 'invalid_forms', $forms_res['error_message'] );
				}
				$parsed_forms = $forms_res['forms'];
			}

			$primary_base  = 'global' === $node ? self::GLOBAL_NODE_BASE_URL : self::CN_NODE_BASE_URL;
			$fallback_base = 'global' === $node ? self::CN_NODE_BASE_URL : self::GLOBAL_NODE_BASE_URL;

			$issue_url           = $primary_base . '/v1/public/challenge/issue';
			$fallback_issue_url  = $fallback_base . '/v1/public/challenge/issue';
			$verify_url          = $primary_base . '/v1/siteverify';
			$fallback_verify_url = $fallback_base . '/v1/siteverify';
			$widget_url          = $primary_base . '/v1/public/widget.js';
			$fallback_widget_url = $fallback_base . '/v1/public/widget.js';

			$manager = WPCaptcha_Interop::get_manager();
			$options = null !== $manager ? $manager->get_options() : new WPCaptcha_Options();

			$update_payload = array(
				'primary_engine'                    => 'wordyeah',
				'fallback_engine'                   => 'wordyeah',
				'wordyeah_site_key'                 => $sitekey,
				'wordyeah_secret_key'               => $secret,
				'wordyeah_provider'                 => $provider,
				'wordyeah_node'                     => $node,
				'wordyeah_endpoint'                 => $issue_url,
				'wordyeah_issue_endpoint'           => $issue_url,
				'wordyeah_fallback_endpoint'        => $fallback_issue_url,
				'wordyeah_fallback_issue_endpoint'  => $fallback_issue_url,
				'wordyeah_verify_endpoint'          => $verify_url,
				'wordyeah_fallback_verify_endpoint' => $fallback_verify_url,
				'wordyeah_widget_url'               => $widget_url,
				'wordyeah_fallback_widget_url'      => $fallback_widget_url,
			);
			if ( null !== $parsed_forms ) {
				$update_payload['enabled_forms'] = $parsed_forms;
			}

			$sanitized = $options->update( $update_payload );

			self::reset_circuit_breakers( 'wordyeah' );

			return array(
				'ok'                                => true,
				'success'                           => true,
				'primary_engine'                    => 'wordyeah',
				'fallback_engine'                   => 'wordyeah',
				'node'                              => $node,
				'provider'                          => $provider,
				'sitekey'                           => $sanitized['wordyeah_site_key'],
				'masked_secret'                     => WPCaptcha_Options::mask_secret( $secret ),
				'secret_is_set'                     => true,
				'wordyeah_endpoint'                 => $sanitized['wordyeah_endpoint'],
				'wordyeah_issue_endpoint'           => $issue_url,
				'wordyeah_fallback_endpoint'        => $sanitized['wordyeah_fallback_endpoint'],
				'wordyeah_fallback_issue_endpoint'  => $fallback_issue_url,
				'wordyeah_verify_endpoint'          => $sanitized['wordyeah_verify_endpoint'],
				'wordyeah_fallback_verify_endpoint' => $sanitized['wordyeah_fallback_verify_endpoint'],
				'wordyeah_widget_url'               => $sanitized['wordyeah_widget_url'],
				'wordyeah_fallback_widget_url'      => $fallback_widget_url,
				'enabled_forms'                     => $sanitized['enabled_forms'],
				'error_code'                        => '',
				'error_message'                     => '',
			);
		}

		/**
		 * Build redacted status report array (safe for JSON/CLI/tests, zero raw secrets).
		 *
		 * @return array
		 */
		public static function build_status_report() {
			$payload  = WPCaptcha_Interop::get_status_payload();
			$settings = isset( $payload['settings'] ) && is_array( $payload['settings'] ) ? $payload['settings'] : array();
			$masked   = array();

			foreach ( WPCaptcha_Options::get_secret_keys() as $secret_key ) {
				$masked[ $secret_key ] = isset( $settings[ $secret_key ] ) ? (string) $settings[ $secret_key ] : '';
			}

			return array(
				'available'          => ! empty( $payload['available'] ),
				'version'            => isset( $payload['version'] ) ? (string) $payload['version'] : '1.0.0',
				'primary_engine'     => isset( $payload['primary_engine'] ) ? (string) $payload['primary_engine'] : 'wordyeah',
				'fallback_engine'    => isset( $payload['fallback_engine'] ) ? (string) $payload['fallback_engine'] : 'wordyeah',
				'fail_open_l1'       => ! empty( $payload['fail_open_l1'] ),
				'server_timeout_sec' => isset( $payload['timeouts']['server_sec'] ) ? (int) $payload['timeouts']['server_sec'] : 3,
				'client_timeout_ms'  => isset( $payload['timeouts']['client_ms'] ) ? (int) $payload['timeouts']['client_ms'] : 3500,
				'masked_secrets'     => $masked,
				'circuit_breaker'    => isset( $payload['circuit_breaker'] ) ? $payload['circuit_breaker'] : array(),
				'daily_stats'        => isset( $payload['daily_stats'] ) ? $payload['daily_stats'] : array(),
				'failopen_count'     => isset( $payload['failopen_count'] ) ? (int) $payload['failopen_count'] : 0,
				'ecosystem'          => isset( $payload['ecosystem'] ) ? $payload['ecosystem'] : array(),
			);
		}

		/**
		 * Execute diagnostic checks and return structured report without any raw secrets.
		 *
		 * @param bool $check_network Whether to probe upstream endpoints via HTTP.
		 * @return array
		 */
		public static function run_doctor( $check_network = true ) {
			$manager = WPCaptcha_Interop::get_manager();
			$checks  = array();
			$overall = 'ok';

			if ( null === $manager ) {
				return array(
					'overall' => 'error',
					'checks'  => array(
						array(
							'name'   => 'runtime',
							'status' => 'error',
							'detail' => 'WPCaptcha engine manager is not booted.',
						),
					),
				);
			}

			$options    = $manager->get_options();
			$primary_id = (string) $options->get( 'primary_engine', 'wordyeah' );
			$primary    = $manager->get_engine( $primary_id );

			$configured = null !== $primary && $primary->is_configured();
			$checks[]   = array(
				'name'   => 'primary_engine',
				'status' => $configured ? 'ok' : 'warn',
				'detail' => sprintf( 'Primary engine %s is %s.', $primary_id, $configured ? 'configured' : 'missing credentials' ),
			);
			if ( ! $configured ) {
				$overall = 'warn';
			}

			$fail_open = (bool) $options->get( 'fail_open_l1', true );
			$checks[]  = array(
				'name'   => 'failopen_l1_guard',
				'status' => $fail_open ? 'ok' : 'warn',
				'detail' => $fail_open
					? 'Fail-Open L1 guard is enabled (honeypot + signed timing + nonce).'
					: 'Fail-Open L1 guard is disabled (Fail-Closed mode active).',
			);

			$circuits = $manager->get_circuit_status();
			foreach ( $circuits as $engine_id => $cb ) {
				$is_open  = 'open' === $cb['state'];
				$checks[] = array(
					'name'   => 'circuit_' . $engine_id,
					'status' => $is_open ? 'warn' : 'ok',
					'detail' => $is_open
						? sprintf( 'Circuit OPEN (%ds remaining, last_error=%s).', (int) $cb['cooldown_remaining_s'], $cb['last_error'] )
						: 'Circuit closed.',
				);
				if ( $is_open ) {
					$overall = 'warn';
				}
			}

			if ( $check_network && null !== $primary && ( function_exists( 'wp_remote_get' ) || function_exists( 'wp_remote_post' ) ) ) {
				$timeout  = (int) $options->get( 'server_timeout_sec', 3 );
				$site_key = (string) $options->get( 'wordyeah_site_key', '' );
				foreach ( $primary->get_health_endpoints() as $url ) {
					$is_issue_ep = false !== strpos( $url, '/challenge/issue' );
					if ( $is_issue_ep && function_exists( 'wp_remote_post' ) ) {
						$resp = wp_remote_post(
							$url,
							array(
								'timeout' => max( 1, $timeout ),
								'headers' => array(
									'Content-Type' => 'application/json',
									'Accept'       => 'application/json',
								),
								'body'    => json_encode( array( 'sitekey' => $site_key ) ),
							)
						);
					} elseif ( function_exists( 'wp_remote_get' ) ) {
						$resp = wp_remote_get( $url, array( 'timeout' => max( 1, $timeout ) ) );
					} else {
						continue;
					}

					if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
						$raw_err  = $resp->get_error_message();
						$safe_err = class_exists( 'WPCaptcha_Admin_Tools', false ) ? WPCaptcha_Admin_Tools::human_transport_error( $raw_err, $timeout ) : 'network_error';
						$checks[] = array(
							'name'   => 'endpoint_probe',
							'status' => 'warn',
							'detail' => sprintf( '%s unreachable (%s).', $url, $safe_err ),
						);
						$overall  = 'warn';
					} else {
						$code     = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
						$ok       = $code >= 200 && $code < 300;
						$checks[] = array(
							'name'   => 'endpoint_probe',
							'status' => $ok ? 'ok' : 'warn',
							'detail' => sprintf( '%s responded HTTP %d.', $url, $code ),
						);
						if ( ! $ok ) {
							$overall = 'warn';
						}
					}
				}
			}

			$ecosystem = WPCaptcha_Interop::get_ecosystem();
			if ( null !== $ecosystem ) {
				$sibling = $ecosystem->detect_sibling_wordyeah();
				if ( ! empty( $sibling['active'] ) ) {
					$checks[] = array(
						'name'   => 'sibling_plugin',
						'status' => 'info',
						'detail' => $sibling['notice'],
					);
				}
			}

			return array(
				'overall' => $overall,
				'checks'  => $checks,
			);
		}

		/**
		 * Reset circuit breakers via engine manager.
		 *
		 * @param string $engine Optional engine slug.
		 * @return array List of engine IDs reset.
		 */
		public static function reset_circuit_breakers( $engine = '' ) {
			$manager = WPCaptcha_Interop::get_manager();
			if ( null === $manager ) {
				return array();
			}

			return $manager->reset_circuit( (string) $engine );
		}

		/**
		 * Parse and validate --forms CSV or array input.
		 *
		 * @param mixed $raw_forms CSV string or array of form slugs.
		 * @return array
		 */
		private static function parse_forms_param( $raw_forms ) {
			$items = array();
			if ( is_string( $raw_forms ) ) {
				$trimmed = strtolower( trim( $raw_forms ) );
				if ( '' === $trimmed || 'none' === $trimmed ) {
					return array(
						'ok'    => true,
						'forms' => array(),
					);
				}
				$items = explode( ',', $trimmed );
			} elseif ( is_array( $raw_forms ) ) {
				$items = $raw_forms;
			} else {
				return array(
					'ok'            => false,
					'error_message' => 'Invalid --forms value: expected comma-separated form slugs.',
				);
			}

			$aliases = array(
				'comments'        => 'comment',
				'wp_login'        => 'login',
				'wp_register'     => 'register',
				'wp_lostpassword' => 'lostpassword',
				'wp_comments'     => 'comment',
			);

			$clean = array();
			foreach ( $items as $item ) {
				if ( ! is_scalar( $item ) ) {
					return array(
						'ok'            => false,
						'error_message' => 'Invalid --forms entry: form slugs must be strings.',
					);
				}
				$slug = strtolower( trim( (string) $item ) );
				if ( '' === $slug ) {
					continue;
				}
				if ( isset( $aliases[ $slug ] ) ) {
					$slug = $aliases[ $slug ];
				}
				if ( ! in_array( $slug, self::$allowed_forms, true ) ) {
					return array(
						'ok'            => false,
						'error_message' => sprintf( 'Invalid form slug in --forms: %s.', preg_replace( '/[^a-z0-9_\-]/', '', $slug ) ),
					);
				}
				$clean[] = $slug;
			}

			return array(
				'ok'    => true,
				'forms' => array_values( array_unique( $clean ) ),
			);
		}

		/**
		 * Build standardized error response for run_setup().
		 *
		 * @param string $code    Machine-readable error code.
		 * @param string $message Safe human-readable message (zero secrets).
		 * @return array
		 */
		private static function setup_error( $code, $message ) {
			return array(
				'ok'            => false,
				'success'       => false,
				'error_code'    => (string) $code,
				'error_message' => (string) $message,
			);
		}

		/**
		 * Output a line to WP-CLI when available.
		 *
		 * @param string $line Text line.
		 * @return void
		 */
		private static function cli_line( $line ) {
			if ( class_exists( 'WP_CLI' ) ) {
				WP_CLI::line( $line );
			}
		}
	}
}
