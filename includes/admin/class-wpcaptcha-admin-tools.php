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

		public static function render( WPCaptcha_Admin $admin ) {
			Wenpai_Admin_Shell::page_head( '诊断日志', '检测节点连通性、复位熔断器并导出配置。' );
			echo '<div class="wenpai-stack">';
			self::render_probe_card( $admin );
			self::render_circuit_and_cli_grid( $admin );
			self::render_export_reset_card();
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

		private static function render_circuit_and_cli_grid( WPCaptcha_Admin $admin ) {
			$circuits = $admin->get_engine_manager()->get_circuit_status();
			$cb_items = array();
			$any_open = false;
			$engine_labels = array(
				'wordyeah'  => '无言验证',
				'turnstile' => 'Cloudflare Turnstile',
				'recaptcha' => 'Google reCAPTCHA.net',
			);
			foreach ( $circuits as $engine_id => $cb ) {
				$is_open  = isset( $cb['state'] ) && 'open' === $cb['state'];
				$any_open = $any_open || $is_open;
				$eid      = (string) $engine_id;
				$cb_items[] = array(
					'label'       => isset( $engine_labels[ $eid ] ) ? $engine_labels[ $eid ] : $eid,
					'value'       => $is_open
						? sprintf( '失败 %d 次 · 冷却剩余 %ds', (int) $cb['consecutive_failures'], (int) $cb['cooldown_remaining_s'] )
						: sprintf( '失败 %d 次 · 正常闭合', (int) $cb['consecutive_failures'] ),
					'state'       => $is_open ? 'bad' : 'ok',
					'state_label' => $is_open ? '熔断中' : '闭合',
				);
			}

			echo '<div class="wenpai-grid-2">';
			Wenpai_Admin_UI::card_open( array(
				'title' => '熔断器状态与重置',
								'icon'  => 'refresh',
				'state' => $any_open ? 'bad' : 'ok',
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
							WPCaptcha_Admin::confirm_attrs_array( '确定清空所有引擎的熔断状态并重新启用主节点？', array( 'title' => '确认重置熔断器', 'ok_label' => '确认重置' ) )
						),
					),
				),
			) );
			echo '</form>';
			Wenpai_Admin_UI::card_close();

			Wenpai_Admin_UI::card_open( array(
				'title' => 'WP-CLI 命令参考',
								'icon'  => 'tools',
			) );
			Wenpai_Admin_UI::code_block( array(
				'lang' => 'bash',
				'code' => "wp wpcaptcha status\nwp wpcaptcha doctor\nwp wpcaptcha reset-circuit",
				'copy' => true,
			) );
			Wenpai_Admin_UI::card_close();
			echo '</div>';
		}

		private static function render_export_reset_card() {
			Wenpai_Admin_UI::card_open( array(
				'title' => '配置导出与恢复默认',
				'icon'  => 'download',
				'class' => 'wenpai-tool-card',
			) );
			echo '<form method="post" action="">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_export_settings">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_export_settings', '_wpnonce' );
			}
			Wenpai_Admin_UI::row( array(
				'icon'         => 'download',
				'title'        => '导出脱敏配置',
				'desc'         => '导出 JSON 配置快照，不含任何服务端密钥明文。',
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
				'label'   => '确认清空已保存的密钥、引擎与表单防护开关并恢复默认',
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
							WPCaptcha_Admin::confirm_attrs_array( '恢复默认将重置主引擎、兜底策略、密钥与所有表单防护开关，此操作不可撤销。', array( 'title' => '恢复默认设置', 'ok_label' => '确认恢复' ) )
						),
					),
				),
			) );
			echo '</form>';
			Wenpai_Admin_UI::card_close();
		}
	}
}
