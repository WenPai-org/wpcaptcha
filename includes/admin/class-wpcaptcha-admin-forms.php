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
			$settings     = $admin->get_options()->get_all();
			$enabled      = isset( $settings['enabled_forms'] ) && is_array( $settings['enabled_forms'] ) ? $settings['enabled_forms'] : array();
			$locked       = self::is_forms_locked();
			$badge        = class_exists( 'WPCaptcha_Multisite_UI', false ) ? WPCaptcha_Multisite_UI::provenance_badge_html( 'enabled_forms' ) : '';
			$unconfigured = ! $admin->get_engine_manager()->is_active_engine_configured();
			$sibling      = $admin->get_ecosystem()->detect_sibling_wordyeah();

			Wenpai_Admin_Shell::page_head( '表单防护' );
			if ( class_exists( 'WPCaptcha_Multisite_UI', false ) ) {
				WPCaptcha_Multisite_UI::render_scope_banner( false, array( 'enabled_forms' ) );
			}
			if ( $unconfigured ) {
				Wenpai_Admin_UI::notice( array(
					'level' => 'warn',
					'text'  => '尚未配置验证密钥，以下表单当前将自动安全放行，不会锁定登录入口；请在「验证引擎」中填写站点公钥与服务端密钥。',
				) );
			} elseif ( ! empty( $sibling['yielding'] ) ) {
				Wenpai_Admin_UI::notice( array(
					'level' => 'warn',
					'text'  => '已检测到独立无言验证插件并自动暂停重叠表单挂载，避免双框冲突；Elementor Pro 表单仍由本插件独立保护。',
				) );
			}
			echo '<form id="wpcaptcha-forms-form" method="post" action="" class="wenpai-stack">';
			echo '<input type="hidden" name="wpcaptcha_action" value="wpcaptcha_save_forms">';
			if ( function_exists( 'wp_nonce_field' ) ) {
				wp_nonce_field( 'wpcaptcha_save_forms', '_wpnonce' );
			}

			self::render_core_forms_card( $enabled, $locked, $badge );
			self::render_third_party_card( $enabled, $locked );

			Wenpai_Admin_UI::savebar( array( 'message' => '表单防护开关已更改', 'submit_label' => '保存设置' ) );
			echo '</form>';
		}

		private static function is_forms_locked() {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return false;
			}
			return class_exists( 'WPCaptcha_Multisite_Store', false ) && WPCaptcha_Multisite_Store::is_key_locked( 'enabled_forms' );
		}

		private static function render_core_forms_card( array $enabled, $locked = false, $badge = '' ) {
			Wenpai_Admin_UI::card_open( array(
				'title'      => 'WordPress 核心表单',
				'icon'       => 'shield-check',
				'state'      => 'ok',
				'extra_html' => $badge,
			) );
			$core_forms = array(
				array( 'key' => 'login', 'title' => '登录表单', 'tip' => '保护后台与前台登录入口，拦截暴力撞库尝试。' ),
				array( 'key' => 'register', 'title' => '用户注册', 'tip' => '拦截批量垃圾账号注册，减少站点脏数据。' ),
				array( 'key' => 'lostpassword', 'title' => '找回密码', 'tip' => '防止恶意触发密码重置邮件消耗发信配额。' ),
				array( 'key' => 'comment', 'title' => '文章评论', 'tip' => '仅对未登录访客生效，已登录管理员默认免检。' ),
			);
			foreach ( $core_forms as $item ) {
				$fid     = 'wpcaptcha-form-' . $item['key'];
				$checked = in_array( $item['key'], $enabled, true );
				Wenpai_Admin_UI::row( array(
					'icon'         => 'shield-check',
					'state'        => $checked ? 'ok' : '',
					'title'        => $item['title'],
					'title_id'     => $fid . '-t',
					'tip'          => $item['tip'],
					'control_html' => self::switch_control_html( $item['key'], $fid, $checked, $locked ),
				) );
			}
			Wenpai_Admin_UI::card_close();
		}

		private static function render_third_party_card( array $enabled, $locked = false ) {
			$detected = self::detect_third_party_plugins();
			Wenpai_Admin_UI::card_open( array(
				'title' => '电商与第三方表单插件',
				'icon'  => 'plug',
			) );
			$ext_forms = array(
				array( 'key' => 'woocommerce', 'title' => 'WooCommerce', 'tip' => '覆盖我的账户登录、注册、找回密码与经典结账下单页。' ),
				array( 'key' => 'cf7', 'title' => 'Contact Form 7', 'tip' => '自动为联系表单注入无感校验字段，并支持 [wpcaptcha] 标签。' ),
				array( 'key' => 'wpforms', 'title' => 'WPForms', 'tip' => '在提交按钮前自动挂载验证组件并拦截异常提交。' ),
				array( 'key' => 'elementor', 'title' => 'Elementor Pro', 'tip' => '在表单组件中自动注入校验并拦截垃圾线索。' ),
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
					'tip'          => $item['tip'],
					'pill'         => array( 'text' => $active ? '已激活' : '未安装', 'state' => $active ? 'ok' : 'mute' ),
					'control_html' => self::switch_control_html( $key, $fid, $checked, $locked ),
				) );
			}
			Wenpai_Admin_UI::card_foot( array(
				'start' => true,
				'meta'  => '保存后生效，未安装的第三方插件可预先保留开关状态。',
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

		private static function switch_control_html( $key, $fid, $checked, $disabled = false ) {
			$name = 'forms[' . $key . ']';
			if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
				return Wenpai_Admin_Settings::switch_html( array(
					'id'         => $fid,
					'name'       => $name,
					'checked'    => (bool) $checked,
					'disabled'   => (bool) $disabled,
					'on'         => '已开启',
					'off'        => '已关闭',
					'labelledby' => $fid . '-t',
				) );
			}
			return '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="1"' . ( $checked ? ' checked' : '' ) . ( $disabled ? ' disabled="disabled"' : '' ) . '>';
		}
	}
}
