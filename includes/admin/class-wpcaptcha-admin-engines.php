<?php
/**
 * WPCaptcha Admin Tab 2: Engines & Failover configuration.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin_Engines' ) ) {

	class WPCaptcha_Admin_Engines {

		public static function render( WPCaptcha_Admin $admin ) {
			$options       = $admin->get_options();
			$settings      = $options->get_all();
			$public        = $options->get_public_snapshot();
			$display       = $admin->get_ecosystem()->get_display();
			$white_labeled = ! empty( $display['whitelabel'] );

			Wenpai_Admin_Shell::page_head( '验证引擎' );
			if ( class_exists( 'WPCaptcha_Multisite_UI', false ) ) {
				WPCaptcha_Multisite_UI::render_scope_banner( false );
			}
			echo '<form id="wpcaptcha-engines-form" method="post" action="" class="wenpai-stack">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_save_engines">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_save_engines', '_wpnonce' );
			}

			self::render_primary_card( $settings, $public, $white_labeled );
			self::render_failover_card( $settings, $public );

			Wenpai_Admin_UI::savebar( array( 'message' => '验证引擎设置已修改', 'submit_label' => '保存设置' ) );
			echo '</form>';
		}

		private static function is_locked_on_subsite( $key ) {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return false;
			}
			return class_exists( 'WPCaptcha_Multisite_Store', false ) && WPCaptcha_Multisite_Store::is_key_locked( (string) $key );
		}

		private static function provenance_arg( $key ) {
			if ( '' === (string) $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return '';
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return '';
			}
			if ( ! class_exists( 'WPCaptcha_Multisite_UI', false ) ) {
				return '';
			}
			$src    = WPCaptcha_Multisite_UI::field_provenance( (string) $key );
			$labels = array(
				'constant'        => '由 wp-config.php 锁定',
				'network_locked'  => '全网锁定',
				'network_default' => '继承全网',
				'site_override'   => '子站自定义',
			);
			return array(
				'source'    => $src,
				'label'     => isset( $labels[ $src ] ) ? $labels[ $src ] : '',
				'field_key' => (string) $key,
			);
		}

		private static function render_primary_card( array $settings, array $public, $white_labeled = false ) {
			Wenpai_Admin_UI::card_open( array(
				'title' => '主验证引擎',
				'icon'  => 'server',
				'state' => 'ok',
			) );

			$primary_locked = self::is_locked_on_subsite( 'primary_engine' );
			$primary_prov   = self::provenance_arg( 'primary_engine' );
			$primary_ctl    = Wenpai_Admin_UI::seg_radio_html( array(
				'name'     => 'primary_engine',
				'value'    => (string) $settings['primary_engine'],
				'label'    => '主验证引擎选择',
				'disabled' => $primary_locked,
				'items'    => array(
					'wordyeah'  => '无言验证',
					'turnstile' => 'Cloudflare Turnstile',
					'recaptcha' => 'Google reCAPTCHA.net',
				),
			) );
			Wenpai_Admin_UI::field_row( array(
				'label'        => '当前主引擎',
				'tip'          => '默认使用无言验证（国内直连）；切换为外部引擎后可在「诊断日志」探测节点连通性。',
				'provenance'   => $primary_prov,
				'locked'       => $primary_locked,
				'control_html' => $primary_ctl,
			) );

			echo self::build_input_row( 'text', 'wordyeah_site_key', '无言 Sitekey', '', (string) $settings['wordyeah_site_key'], 'wpcap_site_...', '用于前台无感挑战签发的无言验证站点公钥。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_secret_row( 'wordyeah_secret_key', '无言 Secret', '留空保存保持已存储的密钥不变。', (string) $public['wordyeah_secret_key'], ! empty( $public['wordyeah_secret_key_is_set'] ), '仅用于服务端票据核验，后台永不回显明文。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$wpcy_active      = class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
				? Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' )
				: WPCaptcha_Options::is_wpcy_active();
			$wpcy_auto_on     = ! empty( $settings['wpcy_passport_auto_issue'] );
			$passport_title   = $white_labeled ? '站点通行证免密签发' : '文派通行证免密签发';
			$passport_tip     = $white_labeled
				? '通过站点身份绑定自动申请并轮换验证密钥，无需手工复制。'
				: '通过文派叶子站点绑定自动申请并轮换无言验证高配额密钥，无需手工复制。';
			$gate_title       = $white_labeled ? '站点通行证免密签发与品牌白标' : '通行证免密签发与全套白标';
			$gate_desc        = $white_labeled
				? '绑定站点通行证后解锁免密签发与品牌白标。'
				: '启用文派叶子后解锁免密签发与全套白标。';
			$gate_active_desc = $white_labeled
				? '已共享站点通行证，免密签发与白标已就绪。'
				: '已联动文派叶子，免密签发与白标已就绪。';
			$wpcy_gate_html   = Wenpai_Admin_UI::unlock_gate_html( array(
				'requires_plugin' => 'wp-china-yes',
				'feature_title'   => $gate_title,
				'feature_desc'    => $gate_desc,
				'active_desc'     => $gate_active_desc,
				'manage_label'    => '打开设置',
				'inline'          => true,
				'whitelabel'      => (bool) $white_labeled,
			) );
			echo self::build_passport_row( $passport_title, $passport_tip, $wpcy_auto_on, ! $wpcy_active, $wpcy_gate_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$defaults    = WPCaptcha_Options::get_defaults();
			$custom_open = (string) $settings['wordyeah_verify_endpoint'] !== (string) $defaults['wordyeah_verify_endpoint']
				|| (string) $settings['wordyeah_fallback_verify_endpoint'] !== (string) $defaults['wordyeah_fallback_verify_endpoint']
				|| (string) $settings['wordyeah_endpoint'] !== (string) $defaults['wordyeah_endpoint']
				|| (string) $settings['wordyeah_fallback_endpoint'] !== (string) $defaults['wordyeah_fallback_endpoint']
				|| (string) $settings['wordyeah_widget_url'] !== (string) $defaults['wordyeah_widget_url'];

			$node_rows  = self::build_input_row( 'url', 'wordyeah_verify_endpoint', '主节点核验地址', '', (string) $settings['wordyeah_verify_endpoint'], 'https://captcha.wenpai.net/v1/siteverify', '默认使用国内边缘加速节点。' );
			$node_rows .= self::build_input_row( 'url', 'wordyeah_fallback_verify_endpoint', '备用节点核验地址', '', (string) $settings['wordyeah_fallback_verify_endpoint'], 'https://captcha.wuyan.org/v1/siteverify', '主节点超时或异常时自动接管核验流量。' );
			$node_rows .= self::build_input_row( 'url', 'wordyeah_endpoint', '主节点挑战签发地址', '', (string) $settings['wordyeah_endpoint'], 'https://captcha.wenpai.net/v1/public/challenge/issue', '前台获取挑战参数的接口地址。' );
			$node_rows .= self::build_input_row( 'url', 'wordyeah_fallback_endpoint', '备用节点挑战签发地址', '', (string) $settings['wordyeah_fallback_endpoint'], 'https://captcha.wuyan.org/v1/public/challenge/issue', '主节点签发超时时自动切换的备用接口。' );
			$node_rows .= self::build_input_row( 'url', 'wordyeah_widget_url', '前端组件脚本地址', '', (string) $settings['wordyeah_widget_url'], 'https://captcha.wenpai.net/v1/public/widget.js', '加载失败时自动回退至备用节点与本地内置脚本。' );

			Wenpai_Admin_UI::fold_list( array(
				'items' => array(
					array(
						'icon'      => 'server',
						'title'     => '自定义无言节点地址',
						'desc'      => '默认已配置主备双节点，仅在自建或私有转发节点时调整。',
						'pill'      => array( 'label' => $custom_open ? '已自定义' : '默认配置', 'tone' => $custom_open ? 'ok' : 'mute' ),
						'body_html' => $node_rows,
						'open'      => $custom_open,
					),
				),
			) );

			Wenpai_Admin_UI::card_close();
		}

		private static function render_failover_card( array $settings, array $public ) {
			$client_fallback_on = 'wordyeah' === (string) $settings['fallback_engine'];
			$circuit_on         = (int) $settings['circuit_breaker_threshold'] <= 5;
			$fail_open_on       = ! empty( $settings['fail_open_l1'] );
			$cn_mirror_on       = ! empty( $settings['recaptcha_use_cn_mirror'] );

			Wenpai_Admin_UI::card_open( array(
				'title' => '超时兜底与熔断策略',
				'icon'  => 'shield-check',
				'state' => 'ok',
			) );

			echo self::build_switch_row( 'client_fallback', '客户端 3.5 秒超时自动兜底', '', $client_fallback_on, false, '', '外部引擎脚本加载超过 3.5 秒时自动切换为无言验证，避免表单卡死。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_switch_row( 'circuit_breaker_enabled', '服务端 3 秒熔断保护', '', $circuit_on, false, '', '核验接口连续 3 次超时（3 秒上限）自动进入 60 秒熔断冷却，避免拖慢登录与结账请求。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_switch_row( 'fail_open_l1', '应急放行保护', '', $fail_open_on, false, '', '上游节点不可达或熔断时，通过本地蜜罐、提交计时与 Nonce 校验放行正常访客提交。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$ts_dep  = array( 'data-wenpai-depends-on' => 'primary_engine', 'data-wenpai-depends-value' => 'turnstile' );
			$rc_dep  = array( 'data-wenpai-depends-on' => 'primary_engine', 'data-wenpai-depends-value' => 'recaptcha' );
			$ext_dep = array( 'data-wenpai-depends-on' => 'primary_engine', 'data-wenpai-depends-value' => '["turnstile","recaptcha"]' );

			$third_party  = self::build_input_row( 'text', 'turnstile_site_key', 'Turnstile Sitekey', '', (string) $settings['turnstile_site_key'], '0x4AAAAAA...', 'Cloudflare Turnstile 站点公钥。', $ts_dep );
			$third_party .= self::build_secret_row( 'turnstile_secret_key', 'Turnstile Secret', '留空保留已保存的密钥。', (string) $public['turnstile_secret_key'], ! empty( $public['turnstile_secret_key_is_set'] ), '', $ts_dep );
			$third_party .= self::build_input_row( 'text', 'recaptcha_site_key', 'reCAPTCHA.net Sitekey', '', (string) $settings['recaptcha_site_key'], '6Lc...', 'Google reCAPTCHA 站点公钥（默认走国内可达域名）。', $rc_dep );
			$third_party .= self::build_secret_row( 'recaptcha_secret_key', 'reCAPTCHA.net Secret', '留空保留已保存的密钥。', (string) $public['recaptcha_secret_key'], ! empty( $public['recaptcha_secret_key_is_set'] ), '', $rc_dep );
			$third_party .= Wenpai_Admin_UI::field_row_html( array(
				'label'        => 'reCAPTCHA 验证模式',
				'tip'          => '请选择与站点密钥类型一致的模式：v3 无感评分或 v2 勾选框。',
				'attrs'        => $rc_dep,
				'control_html' => Wenpai_Admin_UI::seg_radio_html( array(
					'name'  => 'recaptcha_mode',
					'value' => isset( $settings['recaptcha_mode'] ) ? (string) $settings['recaptcha_mode'] : 'v3',
					'label' => 'reCAPTCHA 验证模式',
					'items' => array(
						'v3' => 'v3 无感评分',
						'v2' => 'v2 勾选框',
					),
				) ),
			) );
			$third_party .= self::build_switch_row( 'recaptcha_use_cn_mirror', '使用 recaptcha.net 国内镜像', '', $cn_mirror_on, false, '', '使用 www.recaptcha.net 替代 google.com，提升国内可达性。', $rc_dep );

			Wenpai_Admin_UI::fold_list( array(
				'attrs' => $ext_dep,
				'items' => array(
					array(
						'icon'      => 'plug',
						'title'     => '第三方引擎凭证（Turnstile / reCAPTCHA.net）',
						'desc'      => '仅在主引擎切换为外部服务时填写，密钥留空即保持不变。',
						'pill'      => array( 'label' => '按需配置', 'tone' => 'mute' ),
						'body_html' => $third_party,
						'open'      => 'wordyeah' !== (string) $settings['primary_engine'],
					),
				),
			) );

			Wenpai_Admin_UI::card_foot( array(
				'start' => true,
				'meta'  => '所有密钥均脱敏存储，页面永不回显明文。',
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function build_passport_row( $title, $tip, $checked, $disabled, $gate_html ) {
			$fid    = 'wpcaptcha-wpcy_passport_auto_issue';
			$switch = class_exists( 'Wenpai_Admin_Settings', false )
				? Wenpai_Admin_Settings::switch_html( array(
					'id'         => $fid,
					'name'       => 'wpcy_passport_auto_issue',
					'checked'    => (bool) $checked,
					'disabled'   => (bool) $disabled,
					'on'         => '已开启',
					'off'        => '已关闭',
					'labelledby' => $fid . '-t',
				) )
				: '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="wpcy_passport_auto_issue" value="1"' . ( $checked ? ' checked' : '' ) . ( $disabled ? ' disabled="disabled"' : '' ) . '>';

			return Wenpai_Admin_UI::field_row_html( array(
				'label'        => $title,
				'for'          => $fid,
				'tip'          => $tip,
				'class'        => $disabled ? 'is-disabled' : '',
				'attrs'        => array(
					'data-wenpai-requires-plugin' => 'wp-china-yes',
					'data-wenpai-plugin-locked'   => $disabled ? '1' : '0',
				),
				'control_html' => $switch . $gate_html,
			) );
		}

		private static function build_input_row( $type, $name, $title, $desc, $value, $placeholder, $tip = '', array $extra_attrs = array() ) {
			$fid      = 'wpcaptcha-' . $name;
			$locked   = self::is_locked_on_subsite( $name );
			$prov     = self::provenance_arg( $name );
			$dis_attr = $locked ? ' disabled="disabled"' : '';
			$input    = '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off"' . $dis_attr . '>';
			$args     = array(
				'label'        => $title,
				'for'          => $fid,
				'provenance'   => $prov,
				'locked'       => $locked,
				'control_html' => $input,
				'desc'         => $desc,
				'tip'          => $tip,
			);
			if ( ! empty( $extra_attrs ) ) {
				$args['attrs'] = $extra_attrs;
			}
			return Wenpai_Admin_UI::field_row_html( $args );
		}

		private static function build_secret_row( $name, $title, $desc, $masked, $is_set, $tip = '', array $extra_attrs = array() ) {
			$fid         = 'wpcaptcha-' . $name;
			$locked      = self::is_locked_on_subsite( $name );
			$prov        = self::provenance_arg( $name );
			$placeholder = $is_set ? '已保存（' . $masked . '），留空保持不变' : '请输入密钥';
			$pill_html   = Wenpai_Admin_UI::pill_html( $is_set ? '已配置' : '未配置', $is_set ? 'ok' : 'mute' );
			$secret_ctl  = Wenpai_Admin_UI::secret_input_html( array(
				'id'          => $fid,
				'name'        => $name,
				'saved'       => (bool) $is_set,
				'placeholder' => $placeholder,
				'disabled'    => $locked,
			) );
			$args        = array(
				'label'        => $title,
				'for'          => $fid,
				'provenance'   => $prov,
				'locked'       => $locked,
				'control_html' => $secret_ctl . ' ' . $pill_html,
				'desc'         => $desc,
				'tip'          => $tip,
			);
			if ( ! empty( $extra_attrs ) ) {
				$args['attrs'] = $extra_attrs;
			}
			return Wenpai_Admin_UI::field_row_html( $args );
		}

		private static function build_switch_row( $name, $title, $desc, $checked, $disabled = false, $requires_plugin = '', $tip = '', array $extra_attrs = array() ) {
			$fid      = 'wpcaptcha-' . $name;
			$map_k    = 'client_fallback' === $name ? 'fallback_engine' : ( 'circuit_breaker_enabled' === $name ? 'circuit_breaker_threshold' : $name );
			$locked   = self::is_locked_on_subsite( $map_k );
			$is_dis   = (bool) $disabled || $locked;
			$badge    = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( $map_k ) : '';
			$sw_arg   = array(
				'id'         => $fid,
				'name'       => $name,
				'checked'    => (bool) $checked,
				'disabled'   => $is_dis,
				'on'         => '已开启',
				'off'        => '已关闭',
				'labelledby' => $fid . '-t',
			);
			if ( '' !== $desc ) {
				$sw_arg['describedby'] = $fid . '-d';
			}
			$switch   = class_exists( 'Wenpai_Admin_Settings', false )
				? Wenpai_Admin_Settings::switch_html( $sw_arg )
				: '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . ( $is_dis ? ' disabled="disabled"' : '' ) . '>';
			$row_args = array(
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'control_html' => ( '' !== $badge ? $badge . ' ' : '' ) . $switch,
			);
			if ( '' !== $desc ) {
				$row_args['desc']    = $desc;
				$row_args['desc_id'] = $fid . '-d';
			}
			if ( '' !== $tip ) {
				$row_args['tip'] = $tip;
			}
			$attrs = $extra_attrs;
			if ( '' !== $requires_plugin ) {
				$attrs['data-wenpai-requires-plugin'] = $requires_plugin;
				$attrs['data-wenpai-plugin-locked']   = $is_dis ? '1' : '0';
				if ( $is_dis ) {
					$row_args['class'] = 'is-disabled';
				}
			}
			if ( ! empty( $attrs ) ) {
				$row_args['attrs'] = $attrs;
			}
			return Wenpai_Admin_UI::row_html( $row_args );
		}
	}
}
