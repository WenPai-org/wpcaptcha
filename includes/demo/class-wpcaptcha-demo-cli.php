<?php
/**
 * WP-CLI command entrypoint for WPCaptcha Demo-Data Fixture Pack (DEMO-STD-2026-21).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Demo_CLI_Command', false ) ) {

	final class WPCaptcha_Demo_CLI_Command {

		public function seed( $args, $assoc_args ) {
			unset( $args );
			$state      = isset( $assoc_args['state'] ) ? (string) $assoc_args['state'] : 'demo';
			$allow_prod = ! empty( $assoc_args['allow-prod'] );
			$result     = WPCaptcha_Demo_Fixtures::seed( $state, $allow_prod );

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
				\WP_CLI::error( $result->get_error_message() );
				return;
			}
			\WP_CLI::success( sprintf(
				'WPCaptcha demo fixture seeded (state=%s, backup=%s).',
				(string) $result['state'],
				! empty( $result['has_backup'] ) ? 'saved' : 'none'
			) );
		}

		public function reset( $args, $assoc_args ) {
			unset( $args );
			$allow_prod = ! empty( $assoc_args['allow-prod'] );
			$result     = WPCaptcha_Demo_Fixtures::reset( $allow_prod );

			if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
				\WP_CLI::error( $result->get_error_message() );
				return;
			}
			\WP_CLI::success( 'WPCaptcha demo fixtures reset and original options restored.' );
		}

		public function status( $args, $assoc_args ) {
			unset( $args );
			$status = WPCaptcha_Demo_Fixtures::status();
			$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

			if ( 'json' === $format ) {
				\WP_CLI::line( (string) json_encode( $status ) );
				return;
			}
			if ( class_exists( '\WP_CLI\Utils' ) || function_exists( '\WP_CLI\Utils\format_items' ) ) {
				$rows = array(
					array(
						'active'       => $status['active'] ? 'yes' : 'no',
						'state'        => $status['state'],
						'has_backup'   => $status['has_backup'] ? 'yes' : 'no',
						'environment'  => $status['environment'],
						'is_multisite' => $status['is_multisite'] ? 'yes' : 'no',
						'seeded_at'    => $status['seeded_at'],
					),
				);
				\WP_CLI\Utils\format_items( $format, $rows, array( 'active', 'state', 'has_backup', 'environment', 'is_multisite', 'seeded_at' ) );
				return;
			}
			\WP_CLI::line( (string) json_encode( $status ) );
		}
	}
}
