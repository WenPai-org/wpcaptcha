<?php
/**
 * WPCaptcha Admin Tab 4: Diagnostics, Node Probe, Circuit Reset & Export Tools.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin_Tools' ) ) {

	class WPCaptcha_Admin_Tools {

		/**
		 * Convert raw HTTP/cURL transport errors into concise human-readable Chinese.
		 *
		 * @param string $raw         Raw error string.
		 * @param int    $timeout_sec Timeout in seconds.
		 * @return string
		 */
		public static function human_transport_error( $raw, $timeout_sec = 3 ) {
			$msg   = trim( (string) $raw );
			$lower = strtolower( $msg );
			if ( '' === $msg ) {
				return '请求失败';
			}
			if ( false !== strpos( $lower, 'timed out' ) || false !== strpos( $lower, 'timeout' ) || false !== strpos( $lower, 'curl error 28' ) ) {
				return sprintf( '连接超时（%d 秒）', max( 1, (int) $timeout_sec ) );
			}
			if ( false !== strpos( $lower, 'could not resolve' ) || false !== strpos( $lower, 'curl error 6' ) ) {
				return '域名无法解析';
			}
			if ( false !== strpos( $lower, 'failed to connect' ) || false !== strpos( $lower, 'connection refused' ) || false !== strpos( $lower, 'curl error 7' ) ) {
				return '无法连接目标节点';
			}
			if ( false !== strpos( $lower, 'ssl' ) || false !== strpos( $lower, 'certificate' ) || false !== strpos( $lower, 'curl error 60' ) || false !== strpos( $lower, 'curl error 51' ) ) {
				return 'SSL 证书校验失败';
			}
			if ( false !== strpos( $lower, 'curl error' ) || false !== strpos( $lower, 'http_request_failed' ) ) {
				return '网络请求失败';
			}
			if ( 'upstream_timeout' === $lower ) {
				return '上游响应超时';
			}
			if ( 'upstream_5xx' === $lower || 'upstream_error' === $lower ) {
				return '上游服务异常';
			}
			return '节点连接异常';
		}

		/**
		 * Build active probe targets based on configured primary and fallback engines (P1-WPC-05).
		 *
		 * @param WPCaptcha_Admin $admin Admin controller.
		 * @return array
		 */
		public static function get_probe_targets( WPCaptcha_Admin $admin ) {
			$settings = $admin->get_options()->get_all();
			$primary  = isset( $settings['primary_engine'] ) ? (string) $settings['primary_engine'] : 'wordyeah';
			$fallback = isset( $settings['fallback_engine'] ) ? (string) $settings['fallback_engine'] : 'wordyeah';
			$targets  = array();

			if ( 'turnstile' === $primary ) {
				$secret = trim( (string) ( $settings['turnstile_secret_key'] ?? '' ) );
				if ( '' !== $secret ) {
					$targets[] = array(
						'label'  => 'Cloudflare Turnstile（主验证接口）',
						'url'    => WPCaptcha_Engine_Turnstile::VERIFY_URL,
						'method' => 'POST',
						'engine' => 'turnstile',
						'secret' => $secret,
					);
				} else {
					$targets[] = array(
						'label'  => 'Cloudflare Turnstile（前端验证脚本）',
						'url'    => WPCaptcha_Engine_Turnstile::WIDGET_SCRIPT_URL,
						'method' => 'GET',
						'engine' => 'turnstile',
					);
				}
			} elseif ( 'recaptcha' === $primary ) {
				$use_cn  = ! empty( $settings['recaptcha_use_cn_mirror'] );
				$rc_name = $use_cn ? 'Google reCAPTCHA.net' : 'Google reCAPTCHA';
				$rc_eng  = $admin->get_engine_manager()->get_engine( 'recaptcha' );
				$secret  = trim( (string) ( $settings['recaptcha_secret_key'] ?? '' ) );
				if ( '' !== $secret ) {
					$verify_url = ( $rc_eng instanceof WPCaptcha_Engine_Recaptcha )
						? $rc_eng->get_verify_url()
						: ( $use_cn ? WPCaptcha_Engine_Recaptcha::CN_VERIFY_URL : WPCaptcha_Engine_Recaptcha::GLOBAL_VERIFY_URL );
					$targets[]  = array(
						'label'  => $rc_name . '（主验证接口）',
						'url'    => $verify_url,
						'method' => 'POST',
						'engine' => 'recaptcha',
						'secret' => $secret,
					);
				} else {
					$script_url = ( $rc_eng instanceof WPCaptcha_Engine_Recaptcha )
						? $rc_eng->get_script_url()
						: ( $use_cn ? WPCaptcha_Engine_Recaptcha::CN_SCRIPT_URL : WPCaptcha_Engine_Recaptcha::GLOBAL_SCRIPT_URL );
					$targets[]  = array(
						'label'  => $rc_name . '（前端验证脚本）',
						'url'    => $script_url,
						'method' => 'GET',
						'engine' => 'recaptcha',
					);
				}
			}

			if ( 'wordyeah' === $primary || 'wordyeah' === $fallback ) {
				$primary_src  = ! empty( $settings['wordyeah_verify_endpoint'] ) ? (string) $settings['wordyeah_verify_endpoint'] : (string) $settings['wordyeah_endpoint'];
				$fallback_src = ! empty( $settings['wordyeah_fallback_verify_endpoint'] ) ? (string) $settings['wordyeah_fallback_verify_endpoint'] : (string) $settings['wordyeah_fallback_endpoint'];
				$role_p       = 'wordyeah' === $primary ? '无言主节点' : '无言兜底主节点';
				$role_b       = 'wordyeah' === $primary ? '无言备用节点' : '无言兜底备用节点';

				$wy_primary  = self::build_healthz_target( $primary_src, 'https://captcha.wenpai.net/healthz', $role_p );
				$wy_fallback = self::build_healthz_target( $fallback_src, 'https://captcha.wuyan.org/healthz', $role_b );
				$targets[]   = $wy_primary;
				if ( $wy_fallback['url'] !== $wy_primary['url'] ) {
					$targets[] = $wy_fallback;
				}
			}

			return $targets;
		}

		private static function build_healthz_target( $endpoint_url, $default_url, $role_label ) {
			$parts = parse_url( (string) $endpoint_url );
			if ( is_array( $parts ) && ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ) {
				$port = ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
				$host = (string) $parts['host'];
				return array(
					'label'  => $host . '（' . $role_label . '）',
					'url'    => $parts['scheme'] . '://' . $host . $port . '/healthz',
					'method' => 'GET',
					'engine' => 'wordyeah',
				);
			}
			$fallback_host = (string) parse_url( $default_url, PHP_URL_HOST );
			return array(
				'label'  => $fallback_host . '（' . $role_label . '）',
				'url'    => $default_url,
				'method' => 'GET',
				'engine' => 'wordyeah',
			);
		}

		/**
		 * Execute active primary/fallback endpoint probes on POST action only.
		 *
		 * @param WPCaptcha_Admin $admin Admin controller.
		 * @return array
		 */
		public static function run_node_probe( WPCaptcha_Admin $admin ) {
			$targets = self::get_probe_targets( $admin );
			$timeout = max( 1, (int) $admin->get_options()->get( 'server_timeout_sec', 3 ) );
			$nodes   = array();
			$all_ok  = true;

			foreach ( $targets as $target ) {
				$start  = microtime( true );
				$method = isset( $target['method'] ) ? strtoupper( (string) $target['method'] ) : 'GET';
				if ( 'POST' === $method && function_exists( 'wp_remote_post' ) ) {
					// wenpai-lint-disable-next-line no-sync-http-on-render -- POST-only node probe invoked from handle_post_actions().
					$resp = wp_remote_post(
						$target['url'],
						array(
							'timeout' => $timeout,
							'body'    => array(
								'secret'   => isset( $target['secret'] ) ? (string) $target['secret'] : '',
								'response' => 'wpcaptcha-healthcheck-probe',
							),
						)
					);
				} else {
					// wenpai-lint-disable-next-line no-sync-http-on-render -- POST-only node probe invoked from handle_post_actions().
					$resp = function_exists( 'wp_remote_get' ) ? wp_remote_get( $target['url'], array( 'timeout' => $timeout ) ) : null;
				}
				$ms = (int) round( ( microtime( true ) - $start ) * 1000 );

				if ( null === $resp || ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) ) {
					$raw_err = is_object( $resp ) && method_exists( $resp, 'get_error_message' ) ? (string) $resp->get_error_message() : '';
					$err     = self::human_transport_error( $raw_err, $timeout );
					$all_ok  = false;
					$nodes[] = array( 'label' => $target['label'], 'url' => $target['url'], 'code' => 0, 'latency_ms' => $ms, 'ok' => false, 'state' => 'bad', 'state_label' => '不可达', 'detail' => sprintf( '%s · %dms', $err, $ms ) );
					continue;
				}

				$code        = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
				$ok          = $code >= 200 && $code < 300;
				$state_label = $ok ? '正常' : '异常';
				$detail      = sprintf( 'HTTP %d · %dms', $code, $ms );

				if ( $ok && 'POST' === $method && function_exists( 'wp_remote_retrieve_body' ) ) {
					$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
					$codes   = ( is_array( $decoded ) && isset( $decoded['error-codes'] ) && is_array( $decoded['error-codes'] ) ) ? $decoded['error-codes'] : array();
					if ( in_array( 'invalid-input-secret', $codes, true ) || in_array( 'missing-input-secret', $codes, true ) ) {
						$ok          = false;
						$state_label = '密钥无效';
						$detail      = sprintf( '服务端密钥无效 · %dms', $ms );
					}
				}

				$all_ok  = $all_ok && $ok;
				$nodes[] = array( 'label' => $target['label'], 'url' => $target['url'], 'code' => $code, 'latency_ms' => $ms, 'ok' => $ok, 'state' => $ok ? 'ok' : 'bad', 'state_label' => $state_label, 'detail' => $detail );
			}

			$checked_at = function_exists( 'wp_date' )
				? (string) wp_date( 'Y-m-d H:i:s' )
				: gmdate( 'Y-m-d H:i:s' ) . ' UTC';
			$result     = array( 'checked_at' => $checked_at, 'all_ok' => $all_ok, 'nodes' => $nodes, 'doctor' => WPCaptcha_CLI::run_doctor( false ) );
			if ( function_exists( 'set_transient' ) ) {
				set_transient( WPCaptcha_Admin::PROBE_TRANSIENT, $result, 600 );
			}
			return $result;
		}

		public static function render( WPCaptcha_Admin $admin ) {
			Wenpai_Admin_Shell::page_head( '诊断日志', '检测节点连通性、复位熔断器并管理配置与卸载保留。' );
			echo '<div class="wenpai-stack">';
			self::render_probe_card( $admin );
			self::render_circuit_card( $admin );
			self::render_export_reset_card( $admin );
			self::render_reference_card();
			echo '</div>';
		}

		private static function render_probe_card( WPCaptcha_Admin $admin ) {
			$probe = function_exists( 'get_transient' ) ? get_transient( WPCaptcha_Admin::PROBE_TRANSIENT ) : false;
			$items = array();
			$meta  = '尚未执行探测，点击右侧按钮发起 3 秒超时只读握手。';

			if ( is_array( $probe ) && ! empty( $probe['nodes'] ) && is_array( $probe['nodes'] ) ) {
				foreach ( $probe['nodes'] as $node ) {
					$items[] = array(
						'label'       => isset( $node['label'] ) ? (string) $node['label'] : '',
						'value'       => isset( $node['detail'] ) ? ( false !== stripos( (string) $node['detail'], 'curl error' ) ? self::human_transport_error( (string) $node['detail'] ) : (string) $node['detail'] ) : '',
						'state'       => isset( $node['state'] ) ? (string) $node['state'] : 'mute',
						'state_label' => isset( $node['state_label'] ) ? (string) $node['state_label'] : '未知',
					);
				}
				if ( ! empty( $probe['checked_at'] ) ) {
					$meta = '上次探测时间：' . (string) $probe['checked_at'];
				}
			} else {
				foreach ( $admin->get_probe_targets() as $target ) {
					$items[] = array(
						'label'       => $target['label'],
						'value'       => $target['url'],
						'state'       => 'mute',
						'state_label' => '待探测',
					);
				}
			}

			Wenpai_Admin_UI::card_open( array(
				'title' => '实时节点连通性测试',
								'icon'  => 'refresh',
				'state' => is_array( $probe ) ? ( ! empty( $probe['all_ok'] ) ? 'ok' : 'warn' ) : '',
			) );
			Wenpai_Admin_UI::status_list( array( 'items' => $items ) );

			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_probe_nodes">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_probe_nodes', '_wpnonce' );
			}
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => $meta,
				'actions' => array( array( 'label' => '探测节点', 'type' => 'submit', 'variant' => 'primary' ) ),
			) );
			echo '</form>';
			Wenpai_Admin_UI::card_close();
		}

		private static function render_circuit_card( WPCaptcha_Admin $admin ) {
			$circuits      = $admin->get_engine_manager()->get_circuit_status();
			$cb_enabled    = (bool) $admin->get_options()->get( 'circuit_breaker_enabled', true );
			$cb_items      = array();
			$any_open      = false;
			$engine_labels = array(
				'wordyeah'  => '无言验证',
				'turnstile' => 'Cloudflare Turnstile',
				'recaptcha' => 'Google reCAPTCHA.net',
			);
			foreach ( $circuits as $engine_id => $cb ) {
				$is_open    = $cb_enabled && isset( $cb['state'] ) && 'open' === $cb['state'];
				$any_open   = $any_open || $is_open;
				$eid        = (string) $engine_id;
				$cb_items[] = array(
					'label'       => isset( $engine_labels[ $eid ] ) ? $engine_labels[ $eid ] : $eid,
					'value'       => ! $cb_enabled
						? '服务端熔断保护已关闭'
						: ( $is_open
							? sprintf( '失败 %d 次 · 冷却剩余 %ds', (int) $cb['consecutive_failures'], (int) $cb['cooldown_remaining_s'] )
							: sprintf( '失败 %d 次 · 正常闭合', (int) $cb['consecutive_failures'] ) ),
					'state'       => ! $cb_enabled ? 'mute' : ( $is_open ? 'bad' : 'ok' ),
					'state_label' => ! $cb_enabled ? '已关闭' : ( $is_open ? '熔断中' : '闭合' ),
				);
			}

			Wenpai_Admin_UI::card_open( array(
				'title' => '熔断器状态与重置',
				'icon'  => 'refresh',
				'state' => ! $cb_enabled ? '' : ( $any_open ? 'bad' : 'ok' ),
				'class' => 'wenpai-tool-card wenpai-tool-card--reset',
			) );
			Wenpai_Admin_UI::status_list( array( 'items' => $cb_items ) );

			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_reset_circuit">';
			echo '<input type="hidden" name="redirect_tab" value="tools">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_reset_circuit', '_wpnonce' );
			}
			Wenpai_Admin_UI::gate( array(
				'name'    => 'wpcaptcha_reset_circuit_gate',
				'label'   => '我已确认上游节点恢复正常，准备复位熔断器',
				'text_id' => 'wpcaptcha-circuit-gate-text',
				'note'    => '复位不会影响已保存的密钥与表单防护开关。',
			) );
			Wenpai_Admin_UI::card_foot( array(
				'actions' => array(
					array(
						'label'      => '重置熔断',
						'type'       => 'submit',
						'variant'    => 'danger',
						'need_apply' => true,
						'attrs'      => array_merge(
							array( 'aria-describedby' => 'wpcaptcha-circuit-gate-text' ),
							WPCaptcha_Admin::confirm_attrs_array( '确定清空全部验证服务的熔断状态并重新启用主节点？', array( 'title' => '确认重置熔断器', 'ok_label' => '确认重置' ) )
						),
					),
				),
			) );
			echo '</form>';
			Wenpai_Admin_UI::card_close();
		}

		private static function render_export_reset_card( WPCaptcha_Admin $admin ) {
			$keep_data = (bool) $admin->get_options()->get( 'keep_data_on_uninstall', false );
			$keep_fid  = 'wpcaptcha-keep_data_on_uninstall';
			$keep_sw   = class_exists( 'Wenpai_Admin_Settings', false )
				? Wenpai_Admin_Settings::switch_html( array(
					'id'         => $keep_fid,
					'name'       => 'keep_data_on_uninstall',
					'checked'    => $keep_data,
					'on'         => '已开启',
					'off'        => '已关闭',
					'labelledby' => $keep_fid . '-t',
				) )
				: '<input type="checkbox" id="' . esc_attr( $keep_fid ) . '" name="keep_data_on_uninstall" value="1"' . ( $keep_data ? ' checked' : '' ) . '>';

			Wenpai_Admin_UI::card_open( array(
				'title' => '配置导出、卸载保留与恢复默认',
				'icon'  => 'download',
				'class' => 'wenpai-tool-card',
			) );
			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_save_tools">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_save_tools', '_wpnonce' );
			}
			Wenpai_Admin_UI::row( array(
				'icon'         => 'shield-check',
				'title'        => '卸载时保留配置与密钥',
				'title_id'     => $keep_fid . '-t',
				'desc'         => '默认关闭：删除插件时将清理本插件的配置、统计与熔断缓存（多站点网络卸载将同步清理各子站配置），绝不触碰站点身份绑定。开启后卸载将保留当前配置。',
				'control_html' => $keep_sw . ' ' . Wenpai_Admin_UI::button_html( array( 'label' => '保存保留设置', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'sm' ) ),
			) );
			echo '</form>';

			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_export_settings">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_export_settings', '_wpnonce' );
			}
			Wenpai_Admin_UI::row( array(
				'icon'         => 'download',
				'title'        => '导出脱敏配置',
				'desc'         => '导出当前配置快照文件，不含任何服务端密钥明文。',
				'control_html' => Wenpai_Admin_UI::button_html( array( 'label' => '导出配置', 'type' => 'submit', 'variant' => 'secondary' ) ),
			) );
			echo '</form>';

			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_reset_settings">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_reset_settings', '_wpnonce' );
			}
			Wenpai_Admin_UI::gate( array(
				'name'    => 'wpcaptcha_reset_settings_gate',
				'label'   => '确认清空已保存的密钥、验证服务与表单防护开关并恢复默认',
				'text_id' => 'wpcaptcha-reset-gate-text',
				'note'    => '此操作将清除全部已保存密钥，建议先导出配置备份。',
			) );
			Wenpai_Admin_UI::card_foot( array(
				'actions' => array(
					array(
						'label'      => '恢复默认',
						'type'       => 'submit',
						'variant'    => 'danger',
						'need_apply' => true,
						'attrs'      => array_merge(
							array( 'aria-describedby' => 'wpcaptcha-reset-gate-text' ),
							WPCaptcha_Admin::confirm_attrs_array( '恢复默认将重置默认验证服务、兜底策略、密钥与所有表单防护开关，此操作不可撤销。', array( 'title' => '恢复默认设置', 'ok_label' => '确认恢复' ) )
						),
					),
				),
			) );
			echo '</form>';
			Wenpai_Admin_UI::card_close();
		}

		private static function render_reference_card() {
			$bypass_on   = WPCaptcha_Engine_Manager::is_login_disabled_by_constant();
			$escape_body = '<p class="wenpai-field__desc">如因密钥配置失误或上游异常需要临时绕过登录页验证，可在站点根目录 wp-config.php 中添加以下常量，排查恢复后请移除：</p>'
				. Wenpai_Admin_UI::code_block_html( array(
					'lang' => 'php',
					'code' => "define( 'WPCAPTCHA_DISABLE_LOGIN', true );",
					'copy' => true,
				) );
			$cli_body = Wenpai_Admin_UI::code_block_html( array(
				'lang' => 'bash',
				'code' => "wp wpcaptcha status\nwp wpcaptcha doctor\nwp wpcaptcha reset-circuit",
				'copy' => true,
			) );

			Wenpai_Admin_UI::card_open( array(
				'title' => '应急逃生与命令行参考',
				'icon'  => 'tools',
			) );
			Wenpai_Admin_UI::fold_list( array(
				'items' => array(
					array(
						'icon'      => 'shield-check',
						'title'     => '登录应急逃生开关（WPCAPTCHA_DISABLE_LOGIN）',
						'desc'      => '在 wp-config.php 中跳过登录页验证的只读应急方案。',
						'pill'      => array( 'label' => $bypass_on ? '已生效' : '未启用', 'tone' => $bypass_on ? 'warn' : 'mute' ),
						'body_html' => $escape_body,
						'open'      => $bypass_on,
					),
					array(
						'icon'      => 'tools',
						'title'     => 'WP-CLI 命令参考',
						'desc'      => '在服务器终端查看状态、执行体检或复位熔断器。',
						'pill'      => array( 'label' => '折叠参考', 'tone' => 'mute' ),
						'body_html' => $cli_body,
						'open'      => false,
					),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}
	}
}
