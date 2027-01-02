<?php
/**
 * Uninstall handler for WPCaptcha.
 *
 * Cleans up WPCaptcha-owned options and transients unless the site owner
 * explicitly opted to retain data via `keep_data_on_uninstall`.
 *
 * IMPORTANT: Never modifies or deletes `wenpai_site_binding`, which is owned
 * by `wp-china-yes`.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wpcaptcha_uninstall_site = static function () {
	$settings = function_exists( 'get_option' )
		? get_option( 'wpcaptcha_settings', array() )
		: array();

	if ( is_array( $settings ) && ! empty( $settings['keep_data_on_uninstall'] ) ) {
		return;
	}

	// Plugin-owned options only. Never touch `wenpai_site_binding` (owned by wp-china-yes).
	$options_to_delete = array(
		'wpcaptcha_settings',
		'wpcaptcha_daily_stats',
		'wpcaptcha_failopen_count',
		'wpcaptcha_l1_signing_secret',
		'wpcaptcha_license_entitlement_cache',
		'wpcaptcha_ms_store',
		'wpcaptcha_telemetry_opt_in',
		'wenpai_eco_services_wpcaptcha',
		'_wpcaptcha_demo_backup',
		'_wpcaptcha_demo_state',
		'_wpcaptcha_demo_stats',
	);

	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpcaptcha' );
	}

	if ( function_exists( 'delete_option' ) ) {
		foreach ( $options_to_delete as $option_name ) {
			delete_option( $option_name );
		}
	}

	// Circuit breaker, health probe, config alert, probe result, and entitlement transients.
	$transients_to_delete = array(
		'wpcaptcha_cb_wordyeah',
		'wpcaptcha_cb_turnstile',
		'wpcaptcha_cb_recaptcha',
		'wpcaptcha_health_wordyeah',
		'wpcaptcha_health_turnstile',
		'wpcaptcha_health_recaptcha',
		'wpcaptcha_config_error_alert',
		'wpcaptcha_admin_probe_result',
		'wpcaptcha_license_entitlement',
	);

	if ( function_exists( 'get_current_user_id' ) ) {
		$uid = (int) get_current_user_id();
		if ( $uid > 0 ) {
			$transients_to_delete[] = 'wpcaptcha_admin_notice_' . $uid;
		}
	}

	if ( function_exists( 'delete_transient' ) ) {
		foreach ( $transients_to_delete as $transient_name ) {
			delete_transient( $transient_name );
		}
	}

	// Best-effort cleanup of per-user flash notice transients in the options table.
	if (
		isset( $GLOBALS['wpdb'] )
		&& is_object( $GLOBALS['wpdb'] )
		&& ! empty( $GLOBALS['wpdb']->options )
		&& method_exists( $GLOBALS['wpdb'], 'prepare' )
		&& method_exists( $GLOBALS['wpdb'], 'query' )
	) {
		$wpdb    = $GLOBALS['wpdb'];
		$options = $wpdb->options;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				'_transient_wpcaptcha_admin_notice_%',
				'_transient_timeout_wpcaptcha_admin_notice_%',
				'_transient_wpcaptcha_l1_used_%',
				'_transient_timeout_wpcaptcha_l1_used_%'
			)
		);
	}
};

if (
	function_exists( 'is_multisite' )
	&& is_multisite()
	&& function_exists( 'get_sites' )
	&& function_exists( 'switch_to_blog' )
	&& function_exists( 'restore_current_blog' )
) {
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( 'wpcaptcha_network_enabled' );
		delete_site_option( 'wpcaptcha_ms_store' );
		delete_site_option( 'wenpai_core_hide_subsite_menu_wpcaptcha' );
	}
	$wpcaptcha_site_ids = get_sites( array( 'fields' => 'ids' ) );
	if ( is_array( $wpcaptcha_site_ids ) ) {
		foreach ( $wpcaptcha_site_ids as $wpcaptcha_site_id ) {
			switch_to_blog( (int) $wpcaptcha_site_id );
			$wpcaptcha_uninstall_site();
			restore_current_blog();
		}
	}
} else {
	$wpcaptcha_uninstall_site();
}
