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

			Wenpai_Admin_Shell::page_head( '引擎与灾备', '选择主验证引擎，配置 3.5 秒客户端超时兜底与 3 秒服务端熔断策略。' );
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
				'sub'   => '默认推荐无言验证，也可切换为 Cloudflare Turnstile 或 Google reCAPTCHA.net。',
				'icon'  => 'server',
				'state' => 'ok',
			) );

			Wenpai_Admin_UI::row( array(
				'icon_html'    => WPCaptcha_Admin::brand_mark_svg(),
				'state'        => 'ok',
				'title'        => '当前主引擎',
				'desc'         => '切换主引擎后，建议在「诊断与日志」中运行一次节点探测。',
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

			echo self::build_input_row( 'url', 'wordyeah_verify_endpoint', '无言主节点核验地址', '默认使用国内边缘加速节点 captcha.wenpai.net。', (string) $settings['wordyeah_verify_endpoint'], 'https://captcha.wenpai.net/v1/siteverify' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_input_row( 'url', 'wordyeah_fallback_verify_endpoint', '无言备用节点核验地址', '主节点异常或超时时自动接管核验流量。', (string) $settings['wordyeah_fallback_verify_endpoint'], 'https://captcha.wuyan.org/v1/siteverify' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_input_row( 'url', 'wordyeah_endpoint', '无言主节点挑战签发地址', '前台获取 PoW 挑战参数的接口地址（POST）。', (string) $settings['wordyeah_endpoint'], 'https://captcha.wenpai.net/v1/public/challenge/issue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_input_row( 'url', 'wordyeah_fallback_endpoint', '无言备用节点挑战签发地址', '主节点签发超时时自动切换的备用签发接口。', (string) $settings['wordyeah_fallback_endpoint'], 'https://captcha.wuyan.org/v1/public/challenge/issue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_input_row( 'url', 'wordyeah_widget_url', '无言前端组件脚本地址', '默认使用 /v1/public/widget.js，加载失败时自动回退至备用节点与本地内置脚本。', (string) $settings['wordyeah_widget_url'], 'https://captcha.wenpai.net/v1/public/widget.js' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_input_row( 'text', 'wordyeah_site_key', '无言 Sitekey', '填写无言验证站点公钥，用于前台无感挑战签发。', (string) $settings['wordyeah_site_key'], 'wpcap_site_...' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_secret_row( 'wordyeah_secret_key', '无言 Secret', '仅用于服务端 HMAC 票据核验。留空保存可保持当前已存储的密钥不变。', (string) $public['wordyeah_secret_key'], ! empty( $public['wordyeah_secret_key_is_set'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$wpcy_active    = class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' )
				? Wenpai_Admin_UI::is_required_plugin_active( 'wp-china-yes' )
				: WPCaptcha_Options::is_wpcy_active();
			$wpcy_auto_on   = ! empty( $settings['wpcy_passport_auto_issue'] );
			$wpcy_gate_html = Wenpai_Admin_UI::unlock_gate_html( array(
				'requires_plugin' => 'wp-china-yes',
				'feature_title'   => '文派通行证免密签发与全套白标',
				'feature_desc'    => '启用文派叶子后自动复用站点通行证免密签发无言验证凭证，并继承全套白标交付策略；手动填写各引擎密钥与表单防护始终免费。',
				'inline'          => true,
				'whitelabel'      => (bool) $white_labeled,
			) );
			echo self::build_switch_row(
				'wpcy_passport_auto_issue',
				'文派通行证免密签发无言验证凭证',
				'自动通过文派叶子站点绑定申请并轮换无言验证高配额密钥，无需手工复制粘贴。',
				$wpcy_auto_on,
				! $wpcy_active,
				'wp-china-yes'
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $wpcy_gate_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			Wenpai_Admin_UI::card_close();
		}

		private static function render_failover_card( array $settings, array $public ) {
			$client_fallback_on = 'wordyeah' === (string) $settings['fallback_engine'];
			$circuit_on         = (int) $settings['circuit_breaker_threshold'] <= 5;
			$fail_open_on       = ! empty( $settings['fail_open_l1'] );
			$cn_mirror_on       = ! empty( $settings['recaptcha_use_cn_mirror'] );

			Wenpai_Admin_UI::card_open( array(
				'title' => '超时兜底与熔断策略',
				'sub'   => '当外部或主节点发生抖动或超时，自动降级至无言验证并防止误拦截。',
				'icon'  => 'shield-check',
				'state' => 'ok',
			) );

			echo self::build_switch_row( 'client_fallback', '客户端 3.5 秒超时自动兜底', '外部引擎脚本加载超过 3.5 秒时自动切换为无言验证，避免表单卡死。', $client_fallback_on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_switch_row( 'circuit_breaker_enabled', '服务端 3 秒熔断保护', '校验接口连续 3 次超时（3 秒上限）自动进入 60 秒熔断冷却，避免拖慢站点请求。', $circuit_on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::build_switch_row( 'fail_open_l1', 'L1 Fail-Open 应急放行', '当上游节点不可达或熔断时，通过本地蜜罐、计时与 Nonce 校验放行正常访客提交。', $fail_open_on ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

			$third_party  = self::build_input_row( 'text', 'turnstile_site_key', 'Turnstile Sitekey', 'Cloudflare Turnstile 站点公钥。', (string) $settings['turnstile_site_key'], '0x4AAAAAA...' );
			$third_party .= self::build_secret_row( 'turnstile_secret_key', 'Turnstile Secret', '留空则保留已保存的 Turnstile 密钥。', (string) $public['turnstile_secret_key'], ! empty( $public['turnstile_secret_key_is_set'] ) );
			$third_party .= self::build_input_row( 'text', 'recaptcha_site_key', 'reCAPTCHA.net Sitekey', 'Google reCAPTCHA 站点公钥（默认走国内可达的 recaptcha.net）。', (string) $settings['recaptcha_site_key'], '6Lc...' );
			$third_party .= self::build_secret_row( 'recaptcha_secret_key', 'reCAPTCHA.net Secret', '留空则保留已保存的 reCAPTCHA 密钥。', (string) $public['recaptcha_secret_key'], ! empty( $public['recaptcha_secret_key_is_set'] ) );
			$third_party .= Wenpai_Admin_UI::row_html( array(
				'title'        => 'reCAPTCHA 验证模式',
				'desc'         => '请选择与您的站点密钥类型一致的模式：v3 无感评分或 v2 勾选框。',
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
			$third_party .= self::build_switch_row( 'recaptcha_use_cn_mirror', '使用 recaptcha.net 国内镜像', '强制使用 www.recaptcha.net 域名替代 google.com，提升国内可达性。', $cn_mirror_on );

			Wenpai_Admin_UI::fold_list( array(
				'items' => array(
					array(
						'title'     => '第三方引擎凭证（Turnstile / reCAPTCHA.net）',
						'desc'      => '仅在主引擎切换为外部服务时需要填写，密钥留空即保持不变。',
						'pill'      => array( 'label' => '按需配置', 'tone' => 'mute' ),
						'body_html' => $third_party,
						'open'      => 'wordyeah' !== (string) $settings['primary_engine'],
					),
				),
			) );

			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '修改后点击保存即可生效，所有密钥均采用脱敏存储且不在页面回显明文。',
				'actions' => array( array( 'label' => '保存引擎配置', 'type' => 'submit', 'variant' => 'primary' ) ),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function build_input_row( $type, $name, $title, $desc, $value, $placeholder ) {
			$fid   = 'wpcaptcha-' . $name;
			$badge = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( $name ) : '';
			return Wenpai_Admin_UI::row_html( array(
				'class'        => 'wpcaptcha-row--input',
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'desc'         => $desc,
				'desc_id'      => $fid . '-d',
				'control_html' => ( '' !== $badge ? $badge . ' ' : '' ) . '<input type="' . esc_attr( $type ) . '" class="wpcaptcha-input--wide" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off" aria-labelledby="' . esc_attr( $fid . '-t' ) . '" aria-describedby="' . esc_attr( $fid . '-d' ) . '">',
			) );
		}

		private static function build_secret_row( $name, $title, $desc, $masked, $is_set ) {
			$fid         = 'wpcaptcha-' . $name;
			$placeholder = $is_set ? '已保存（' . $masked . '），留空保持不变' : '请输入密钥';
			$input       = '<input type="password" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="new-password" spellcheck="false" aria-labelledby="' . esc_attr( $fid . '-t' ) . '" aria-describedby="' . esc_attr( $fid . '-d' ) . '">';
			$reveal      = '<button type="button" class="btn btn-ghost wenpai-field__reveal" data-wenpai-reveal aria-pressed="false" aria-controls="' . esc_attr( $fid ) . '" data-wenpai-reveal-show="显示" data-wenpai-reveal-hide="隐藏">显示</button>';
			return Wenpai_Admin_UI::row_html( array(
				'class'        => 'wpcaptcha-row--input',
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'desc'         => $desc,
				'desc_id'      => $fid . '-d',
				'pill'         => $is_set ? array( 'text' => '已配置', 'state' => 'ok' ) : array( 'text' => '未配置', 'state' => 'mute' ),
				'control_html' => '<span class="wenpai-field__secret">' . $input . $reveal . '</span>',
			) );
		}

		private static function build_switch_row( $name, $title, $desc, $checked, $disabled = false, $requires_plugin = '' ) {
			$fid    = 'wpcaptcha-' . $name;
			$map_k  = 'client_fallback' === $name ? 'fallback_engine' : ( 'circuit_breaker_enabled' === $name ? 'circuit_breaker_threshold' : $name );
			$badge  = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( $map_k ) : '';
			$switch = class_exists( 'Wenpai_Admin_Settings', false )
				? Wenpai_Admin_Settings::switch_html( array(
					'id'          => $fid,
					'name'        => $name,
					'checked'     => (bool) $checked,
					'disabled'    => (bool) $disabled,
					'on'          => '已开启',
					'off'         => '已关闭',
					'labelledby'  => $fid . '-t',
					'describedby' => $fid . '-d',
				) )
				: '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . ( $disabled ? ' disabled="disabled"' : '' ) . '>';
			$row_args = array(
				'title'        => $title,
				'title_id'     => $fid . '-t',
				'desc'         => $desc,
				'desc_id'      => $fid . '-d',
				'control_html' => ( '' !== $badge ? $badge . ' ' : '' ) . $switch,
			);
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
