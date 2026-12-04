<?php
/**
 * WP-CLI commands for WPCaptcha: status, doctor, and reset-circuit.
 * Never prints raw secrets or PII.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_CLI' ) ) {

	class WPCaptcha_CLI {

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

			if ( $check_network && null !== $primary && function_exists( 'wp_remote_get' ) ) {
				$timeout = (int) $options->get( 'server_timeout_sec', 3 );
				foreach ( $primary->get_health_endpoints() as $url ) {
					$resp = wp_remote_get( $url, array( 'timeout' => max( 1, $timeout ) ) );
					if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
						$checks[] = array(
							'name'   => 'endpoint_probe',
							'status' => 'warn',
							'detail' => sprintf( '%s unreachable (%s).', $url, $resp->get_error_message() ),
						);
						$overall  = 'warn';
					} else {
						$code     = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 200;
						$ok       = $code > 0 && $code < 500;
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
