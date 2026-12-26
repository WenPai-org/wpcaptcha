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

			Wenpai_Admin_Shell::page_head( '引擎与灾备', '配置主验证引擎、站点密钥与防锁死兜底策略。' );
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

			Wenpai_Admin_UI::savebar( array( 'message' => '引擎与灾备设置已修改', 'submit_label' => '保存设置' ) );
			echo '</form>';
		}

		private static function render_primary_card( array $settings, array $public, $white_labeled = false ) {
			Wenpai_Admin_UI::card_open( array(
				'title' => '主验证引擎',
				'icon'  => 'server',
				'state' => 'ok',
			) );

			Wenpai_Admin_UI::row( array(
				'icon_html'    => WPCaptcha_Admin::brand_mark_svg(),
				'state'        => 'ok',
				'title'        => '当前主引擎',
				'tip'          => '默认推荐无言验证（国内直连）；切换为外部引擎后建议到「诊断与日志」探测节点连通性。',
				'control_html' => Wenpai_Admin_UI::seg_radio_html( array(
					'name'  => 'primary_engine',
					'value' => (string) $settings['primary_engine'],
					'label' => '主验证引擎选择',
					'items' => array(
						'wordyeah'  => '无言验证 推荐',
						'turnstile' => 'Cloudflare Turnstile',
						'recaptcha' => 'Google reCAPTCHA.net',
					),
				) ),
			) );

			echo self::build_input_row( 'text', 'wordyeah_site_key', '无言 Sitekey', '', (string) $settings['wordyeah_site_key'], 'wpcap_site_...', '用于前台无感挑战签发的无言验证站点公钥。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_secret_row( 'wordyeah_secret_key', '无言 Secret', '留空保存保持已存储的密钥不变。', (string) $public['wordyeah_secret_key'], ! empty( $public['wordyeah_secret_key_is_set'] ), '仅用于服务端票据核验，后台永不回显明文。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$wpcy_active    = class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
				? Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' )
				: WPCaptcha_Options::is_wpcy_active();
			$wpcy_auto_on   = ! empty( $settings['wpcy_passport_auto_issue'] );
			$passport_title = $white_labeled ? '站点通行证免密签发验证凭证' : '文派通行证免密签发无言验证凭证';
			$passport_tip   = $white_labeled
				? '通过站点身份绑定自动申请并轮换验证密钥，无需手工复制。'
				: '通过文派叶子站点绑定自动申请并轮换无言验证高配额密钥，无需手工复制。';
			$gate_title     = $white_labeled ? '站点通行证免密签发与品牌白标' : '文派通行证免密签发与全套白标';
			$gate_desc      = $white_labeled
				? '绑定站点通行证后解锁免密签发与品牌白标。'
				: '启用文派叶子后解锁免密签发与全套白标。';
			$gate_active_desc = $white_labeled
				? '已共享站点通行证，免密签发与白标已就绪。'
				: '已联动文派叶子，免密签发与白标已就绪。';
			$wpcy_gate_html = Wenpai_Admin_UI::unlock_gate_html( array(
				'requires_plugin' => 'wp-china-yes',
				'feature_title'   => $gate_title,
				'feature_desc'    => $gate_desc,
				'active_desc'     => $gate_active_desc,
				'manage_label'    => '打开设置',
				'inline'          => true,
				'whitelabel'      => (bool) $white_labeled,
			) );
			echo self::build_switch_row(
				'wpcy_passport_auto_issue',
				$passport_title,
				'',
				$wpcy_auto_on,
				! $wpcy_active,
				'wp-china-yes',
				$passport_tip
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $wpcy_gate_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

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

			$third_party  = self::build_input_row( 'text', 'turnstile_site_key', 'Turnstile Sitekey', '', (string) $settings['turnstile_site_key'], '0x4AAAAAA...', 'Cloudflare Turnstile 站点公钥。' );
			$third_party .= self::build_secret_row( 'turnstile_secret_key', 'Turnstile Secret', '留空保留已保存的密钥。', (string) $public['turnstile_secret_key'], ! empty( $public['turnstile_secret_key_is_set'] ) );
			$third_party .= self::build_input_row( 'text', 'recaptcha_site_key', 'reCAPTCHA.net Sitekey', '', (string) $settings['recaptcha_site_key'], '6Lc...', 'Google reCAPTCHA 站点公钥（默认走国内可达域名）。' );
			$third_party .= self::build_secret_row( 'recaptcha_secret_key', 'reCAPTCHA.net Secret', '留空保留已保存的密钥。', (string) $public['recaptcha_secret_key'], ! empty( $public['recaptcha_secret_key_is_set'] ) );
			$third_party .= Wenpai_Admin_UI::row_html( array(
				'title'        => 'reCAPTCHA 验证模式',
				'tip'          => '请选择与站点密钥类型一致的模式：v3 无感评分或 v2 勾选框。',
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
			$third_party .= self::build_switch_row( 'recaptcha_use_cn_mirror', '使用 recaptcha.net 国内镜像', '', $cn_mirror_on, false, '', '使用 www.recaptcha.net 替代 google.com，提升国内可达性。' );

			Wenpai_Admin_UI::fold_list( array(
				'items' => array(
					array(
						'title'     => '第三方引擎凭证（Turnstile / reCAPTCHA.net）',
						'desc'      => '仅在主引擎切换为外部服务时填写，密钥留空即保持不变。',
						'pill'      => array( 'label' => '按需配置', 'tone' => 'mute' ),
						'body_html' => $third_party,
						'open'      => 'wordyeah' !== (string) $settings['primary_engine'],
					),
				),
			) );

			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '所有密钥均脱敏存储，页面永不回显明文。',
				'actions' => array( array( 'label' => '保存引擎配置', 'type' => 'submit', 'variant' => 'primary' ) ),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function build_input_row( $type, $name, $title, $desc, $value, $placeholder, $tip = '' ) {
			$fid   = 'wpcaptcha-' . $name;
			$badge = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( $name ) : '';
			$args  = array(
				'class'        => 'wpcaptcha-row--input',
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'control_html' => ( '' !== $badge ? $badge . ' ' : '' ) . '<input type="' . esc_attr( $type ) . '" class="wpcaptcha-input--wide" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" aria-labelledby="' . esc_attr( $fid . '-t' ) . '"' . ( '' !== $desc ? ' aria-describedby="' . esc_attr( $fid . '-d' ) . '"' : '' ) . '>',
			);
			if ( '' !== $desc ) {
				$args['desc']    = $desc;
				$args['desc_id'] = $fid . '-d';
			}
			if ( '' !== $tip ) {
				$args['tip'] = $tip;
			}
			return Wenpai_Admin_UI::row_html( $args );
		}

		private static function build_secret_row( $name, $title, $desc, $masked, $is_set, $tip = '' ) {
			$fid         = 'wpcaptcha-' . $name;
			$placeholder = $is_set ? '已保存（' . $masked . '），留空保持不变' : '请输入密钥';
			$input       = '<input type="password" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="new-password" spellcheck="false" data-wenpai-secret="1" aria-labelledby="' . esc_attr( $fid . '-t' ) . '" aria-describedby="' . esc_attr( $fid . '-d' ) . '">';
			$reveal      = '<button type="button" class="btn btn-ghost wenpai-field__reveal" data-wenpai-reveal aria-pressed="false" aria-controls="' . esc_attr( $fid ) . '" data-wenpai-reveal-show="显示" data-wenpai-reveal-hide="隐藏">显示</button>';
			$args        = array(
				'class'        => 'wpcaptcha-row--input',
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'desc'         => $desc,
				'desc_id'      => $fid . '-d',
				'pill'         => $is_set ? array( 'text' => '已配置', 'state' => 'ok' ) : array( 'text' => '未配置', 'state' => 'mute' ),
				'control_html' => '<span class="wenpai-field__secret">' . $input . $reveal . '</span>',
			);
			if ( '' !== $tip ) {
				$args['tip'] = $tip;
			}
			return Wenpai_Admin_UI::row_html( $args );
		}

		private static function build_switch_row( $name, $title, $desc, $checked, $disabled = false, $requires_plugin = '', $tip = '' ) {
			$fid    = 'wpcaptcha-' . $name;
			$map_k  = 'client_fallback' === $name ? 'fallback_engine' : ( 'circuit_breaker_enabled' === $name ? 'circuit_breaker_threshold' : $name );
			$badge  = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( $map_k ) : '';
			$sw_arg = array(
				'id'         => $fid,
				'name'       => $name,
				'checked'    => (bool) $checked,
				'disabled'   => (bool) $disabled,
				'on'         => '已开启',
				'off'        => '已关闭',
				'labelledby' => $fid . '-t',
			);
			if ( '' !== $desc ) {
				$sw_arg['describedby'] = $fid . '-d';
			}
			$switch = class_exists( 'Wenpai_Admin_Settings', false )
				? Wenpai_Admin_Settings::switch_html( $sw_arg )
				: '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . ( $disabled ? ' disabled="disabled"' : '' ) . '>';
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
			if ( '' !== $requires_plugin ) {
				$row_args['attrs'] = array(
					'data-wenpai-requires-plugin' => $requires_plugin,
					'data-wenpai-plugin-locked'   => $disabled ? '1' : '0',
				);
				if ( $disabled ) {
					$row_args['class'] = 'is-disabled';
				}
			}
			return Wenpai_Admin_UI::row_html( $row_args );
		}
	}
}
