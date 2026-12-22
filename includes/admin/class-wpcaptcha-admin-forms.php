<?php
/**
 * WPCaptcha Admin Tab 3: Form Protection toggles.
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin_Forms' ) ) {

	class WPCaptcha_Admin_Forms {

		public static function render( WPCaptcha_Admin $admin ) {
			$settings = $admin->get_options()->get_all();
			$enabled  = isset( $settings['enabled_forms'] ) && is_array( $settings['enabled_forms'] ) ? $settings['enabled_forms'] : array();

			Wenpai_Admin_Shell::page_head( '表单防护', '选择需要接入人机核验的表单入口。已登录管理员在评论场景默认免检。' );
			if ( class_exists( 'WPCaptcha_Multisite_UI', false ) ) {
				WPCaptcha_Multisite_UI::render_scope_banner( false, array( 'enabled_forms' ) );
			}
			echo '<form id="wpcaptcha-forms-form" method="post" action="" class="wenpai-stack">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_save_forms">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_save_forms', '_wpnonce' );
			}

			self::render_core_forms_card( $enabled );
			self::render_third_party_card( $enabled );

			Wenpai_Admin_UI::savebar( array( 'message' => '表单防护开关已更改', 'submit_label' => '保存设置' ) );
			echo '</form>';
		}

		private static function render_core_forms_card( array $enabled ) {
			Wenpai_Admin_UI::card_open( array(
				'title' => 'WordPress 核心表单',
				'sub'   => '原生挂载至 WordPress 登录、注册、找回密码与评论提交钩子。',
				'icon'  => 'shield-check',
				'state' => 'ok',
			) );
			$core_forms = array(
				array( 'key' => 'login', 'title' => '登录表单', 'desc' => '保护 wp-login.php 与前台登录入口，拦截暴力撞库尝试。' ),
				array( 'key' => 'register', 'title' => '用户注册', 'desc' => '拦截批量垃圾账号注册，降低数据库脏数据。' ),
				array( 'key' => 'lostpassword', 'title' => '找回密码', 'desc' => '防止恶意触发密码重置邮件消耗发信配额。' ),
				array( 'key' => 'comment', 'title' => '文章评论', 'desc' => '仅对未登录访客生效，减少垃圾评论。' ),
			);
			foreach ( $core_forms as $item ) {
				$fid     = 'wpcaptcha-form-' . $item['key'];
				$checked = in_array( $item['key'], $enabled, true );
				Wenpai_Admin_UI::row( array(
					'icon'         => 'shield-check',
					'state'        => $checked ? 'ok' : '',
					'title'        => $item['title'],
					'title_id'     => $fid . '-t',
					'desc'         => $item['desc'],
					'desc_id'      => $fid . '-d',
					'control_html' => self::switch_control_html( $item['key'], $fid, $checked ),
				) );
			}
			Wenpai_Admin_UI::card_close();
		}

		private static function render_third_party_card( array $enabled ) {
			$detected = self::detect_third_party_plugins();
			Wenpai_Admin_UI::card_open( array(
				'title' => '电商与第三方表单插件',
				'sub'   => '自动探测当前站点已激活的扩展插件，未安装插件可预留配置。',
				'icon'  => 'plug',
			) );
			$ext_forms = array(
				array( 'key' => 'woocommerce', 'title' => 'WooCommerce', 'on' => '覆盖我的账户登录、注册、找回密码与经典结账下单页。', 'off' => '未检测到已激活的 WooCommerce 插件，安装激活后即可生效。' ),
				array( 'key' => 'cf7', 'title' => 'Contact Form 7', 'on' => '自动为联系表单注入无感校验字段，支持 [wpcaptcha] 标签。', 'off' => '未检测到已激活的 Contact Form 7 插件，安装激活后即可生效。' ),
				array( 'key' => 'wpforms', 'title' => 'WPForms', 'on' => '自动在 WPForms 提交按钮前挂载验证组件并拦截异常提交。', 'off' => '未检测到已激活的 WPForms 插件，安装激活后即可生效。' ),
				array( 'key' => 'elementor', 'title' => 'Elementor Pro', 'on' => '在 Elementor Pro 表单组件中自动注入校验并拦截垃圾线索。', 'off' => '未检测到已激活的 Elementor Pro 插件，安装激活后即可生效。' ),
			);
			foreach ( $ext_forms as $item ) {
				$key     = $item['key'];
				$active  = ! empty( $detected[ $key ] );
				$checked = in_array( $key, $enabled, true );
				$fid     = 'wpcaptcha-form-' . $key;
				Wenpai_Admin_UI::row( array(
					'icon'         => 'plug',
					'state'        => $active ? 'ok' : '',
					'title'        => $item['title'],
					'title_id'     => $fid . '-t',
					'desc'         => $active ? $item['on'] : $item['off'],
					'desc_id'      => $fid . '-d',
					'pill'         => array( 'text' => $active ? '已激活' : '未安装', 'state' => $active ? 'ok' : 'mute' ),
					'control_html' => self::switch_control_html( $key, $fid, $checked ),
				) );
			}
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '开关状态保存后即时生效，无需清理页面缓存。',
				'actions' => array( array( 'label' => '保存表单防护', 'type' => 'submit', 'variant' => 'primary' ) ),
			) );
			Wenpai_Admin_UI::card_close();
		}

		public static function detect_third_party_plugins() {
			return array(
				'woocommerce' => class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' ),
				'cf7'         => defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7', false ),
				'wpforms'     => function_exists( 'wpforms' ) || defined( 'WPFORMS_VERSION' ),
				'elementor'   => defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( 'ElementorPro\\Plugin', false ),
			);
		}

		private static function switch_control_html( $key, $fid, $checked ) {
			$name = 'forms[' . $key . ']';
			if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
				return Wenpai_Admin_Settings::switch_html( array(
					'id'          => $fid,
					'name'        => $name,
					'checked'     => (bool) $checked,
					'on'          => '已开启',
					'off'         => '已关闭',
					'labelledby'  => $fid . '-t',
					'describedby' => $fid . '-d',
				) );
			}
			return '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . '>';
		}
	}
}
