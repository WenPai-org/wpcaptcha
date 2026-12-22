<?php
/**
 * WPCaptcha Admin Tab 1: Overview (Normal / Empty / Circuit-Open real states).
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin_Overview' ) ) {

	class WPCaptcha_Admin_Overview {

		public static function render( WPCaptcha_Admin $admin ) {
			$settings       = $admin->get_options()->get_all();
			$engine_manager = $admin->get_engine_manager();
			$ecosystem      = $admin->get_ecosystem();
			$open_circuits  = self::collect_open_circuits( $engine_manager->get_circuit_status() );

			Wenpai_Admin_Shell::page_head( '概览', '查看当前人机核验状态、双节点健康、近 7 日核验摘要与文派生态联动。' );
			echo '<div class="wenpai-stack">';
			if ( class_exists( 'WPCaptcha_Multisite_UI', false ) ) {
				WPCaptcha_Multisite_UI::render_scope_banner( false );
			}

			if ( ! empty( $open_circuits ) ) {
				self::render_circuit_open_section( $admin, $open_circuits, $settings, $engine_manager );
			} elseif ( self::is_primary_unconfigured( $settings ) ) {
				self::render_empty_section( $admin, $ecosystem );
			} else {
				self::render_normal_section( $admin, $settings );
			}

			self::render_metrics_card( $engine_manager );
			self::render_ecosystem_card( $ecosystem );
			echo '</div>';
		}

		private static function render_circuit_open_section( WPCaptcha_Admin $admin, array $open_circuits, array $settings, WPCaptcha_Engine_Manager $engine_manager ) {
			$names = array();
			foreach ( $open_circuits as $id => $cb ) {
				$names[] = self::engine_label( $id ) . '（剩余 ' . (int) $cb['cooldown_remaining_s'] . ' 秒）';
			}
			Wenpai_Admin_UI::notice( array(
				'level' => 'bad',
				'wrap'  => false,
				'text'  => '服务端熔断器已触发：' . implode( '、', $names ) . '。请前往「诊断与日志」检查节点或重置熔断器。',
			) );

			Wenpai_Admin_UI::card_open();
			Wenpai_Admin_UI::section_title( array( 'title' => '异常与熔断详情' ) );
			foreach ( $open_circuits as $id => $cb ) {
				$reason = '' !== $cb['last_error'] ? $cb['last_error'] : 'upstream_timeout';
				Wenpai_Admin_UI::row( array(
					'icon'  => 'server',
					'state' => 'bad',
					'title' => '熔断引擎：' . self::engine_label( $id ),
					'desc'  => sprintf( '连续失败 %d 次（原因：%s），冷却剩余 %d 秒。', (int) $cb['consecutive_failures'], $reason, (int) $cb['cooldown_remaining_s'] ),
					'pill'  => array( 'text' => '熔断冷却中', 'state' => 'bad' ),
				) );
			}
			$failopen_on = ! empty( $settings['fail_open_l1'] );
			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => $failopen_on ? 'warn' : 'bad',
				'title' => 'L1 Fail-Open 应急放行',
				'desc'  => $failopen_on
					? sprintf( '应急放行已开启，累计放行 %d 次正常访客提交，保障登录与下单不中断。', $engine_manager->get_failopen_count() )
					: '当前为 Fail-Closed 严格模式，上游熔断期间请求将被拦截。',
				'pill'  => array( 'text' => $failopen_on ? '生效中' : '已关闭', 'state' => $failopen_on ? 'warn' : 'bad' ),
			) );
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '确认网络恢复后可在诊断页提前复位熔断器。',
				'actions' => array(
					array( 'label' => '前往诊断与日志', 'href' => $admin->get_tab_url( 'tools' ), 'variant' => 'primary' ),
					array( 'label' => '引擎与灾备', 'href' => $admin->get_tab_url( 'engines' ), 'variant' => 'ghost' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_empty_section( WPCaptcha_Admin $admin, WPCaptcha_Ecosystem $ecosystem ) {
			Wenpai_Admin_UI::card_open();
			Wenpai_Admin_UI::empty_state( array(
				'icon'   => 'shield-check',
				'text'   => '尚未配置验证码站点密钥',
				'meta'   => '前往「引擎与灾备」填写无言验证或第三方引擎 Sitekey 与 Secret 后，即可开始保护 WordPress 表单。',
				'action' => array( 'label' => '前往引擎与灾备配置', 'variant' => 'primary', 'href' => $admin->get_tab_url( 'engines' ) ),
			) );
			Wenpai_Admin_UI::card_close();

			$binding = $ecosystem->get_site_binding();
			Wenpai_Admin_UI::next( array(
				'icon'    => 'plug',
				'title'   => $binding['bound'] ? '已检测到 wp-china-yes 站点绑定' : '下一步：选择需要防护的表单入口',
				'desc'    => $binding['bound'] ? '站点已接入文派生态，配置好无言密钥后即可一键覆盖核心与第三方表单。' : '可按需开启登录、注册、找回密码、评论及 WooCommerce 等表单防护。',
				'actions' => array( array( 'label' => '查看表单防护', 'href' => $admin->get_tab_url( 'forms' ), 'variant' => 'secondary' ) ),
			) );
		}

		private static function render_normal_section( WPCaptcha_Admin $admin, array $settings ) {
			$primary      = (string) $settings['primary_engine'];
			$failopen_on  = ! empty( $settings['fail_open_l1'] );
			$primary_host = self::extract_host( (string) $settings['wordyeah_verify_endpoint'], 'captcha.wenpai.net' );
			$backup_host  = self::extract_host( (string) $settings['wordyeah_fallback_verify_endpoint'], 'captcha.wuyan.org' );

			Wenpai_Admin_UI::card_open( array( 'attrs' => array( 'id' => 'wpcaptcha-overview-status' ) ) );
			Wenpai_Admin_UI::section_title( array( 'title' => '运行状态' ) );
			Wenpai_Admin_UI::row( array(
				'icon_html' => WPCaptcha_Admin::brand_mark_svg(),
				'state'     => 'ok',
				'title'     => '当前主引擎：' . self::engine_label( $primary ),
				'desc'      => 'wordyeah' === $primary ? '原生推荐引擎，国内直连加载，无需额外配置外部代理。' : '外部主引擎运行中，客户端 3.5 秒超时可自动兜底至无言验证。',
				'pill'      => array( 'text' => '运行中', 'state' => 'ok' ),
			) );
			Wenpai_Admin_UI::row( array(
				'icon'        => 'server',
				'state'       => 'ok',
				'title'       => '双节点地址',
				'desc'        => $primary_host . ' · ' . $backup_host,
				'desc_is_url' => true,
				'pill'        => array( 'text' => '双活就绪', 'state' => 'ok' ),
			) );
			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => $failopen_on ? 'ok' : 'warn',
				'title' => '熔断器与应急放行',
				'desc'  => sprintf( '服务端 %d 秒超时熔断（阈值 %d 次 / 冷却 %d 秒） · L1 Fail-Open %s。', (int) $settings['server_timeout_sec'], (int) $settings['circuit_breaker_threshold'], (int) $settings['circuit_breaker_cooldown_sec'], $failopen_on ? '已开启' : '已关闭' ),
				'pill'  => array( 'text' => '熔断关闭', 'state' => 'ok' ),
			) );
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '主引擎、兜底阈值与密钥在「引擎与灾备」中配置。',
				'actions' => array(
					array( 'label' => '引擎与灾备', 'href' => $admin->get_tab_url( 'engines' ) ),
					array( 'label' => '诊断与日志', 'href' => $admin->get_tab_url( 'tools' ), 'variant' => 'ghost' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_metrics_card( WPCaptcha_Engine_Manager $engine_manager ) {
			$totals = array( 'verified' => 0, 'blocked' => 0, 'fallback_triggered' => 0, 'failopen_passed' => 0 );
			for ( $i = 0; $i < 7; $i++ ) {
				$stats = $engine_manager->get_daily_stats( gmdate( 'Y-m-d', strtotime( '-' . $i . ' days' ) ) );
				foreach ( $totals as $k => $v ) {
					$totals[ $k ] += isset( $stats[ $k ] ) ? (int) $stats[ $k ] : 0;
				}
			}
			Wenpai_Admin_UI::card_open( array( 'attrs' => array( 'id' => 'wpcaptcha-overview-metrics' ) ) );
			Wenpai_Admin_UI::section_title( array( 'title' => '近 7 日核验摘要' ) );
			Wenpai_Admin_UI::statbar( array(
				'items' => array(
					array( 'label' => '核验通过', 'value' => number_format( $totals['verified'] ), 'unit' => '次' ),
					array( 'label' => '拦截次数', 'value' => number_format( $totals['blocked'] ), 'unit' => '次' ),
					array( 'label' => '自动兜底', 'value' => number_format( $totals['fallback_triggered'] ), 'unit' => '次' ),
					array( 'label' => 'Fail-Open 放行', 'value' => number_format( $totals['failopen_passed'] ), 'unit' => '次' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_ecosystem_card( WPCaptcha_Ecosystem $ecosystem ) {
			$summary       = $ecosystem->get_status_summary();
			$binding       = $summary['site_binding'];
			$sibling       = $summary['sibling_plugin'];
			$white_labeled = ! empty( $summary['white_labeled'] );
			$tier_map      = array( 'free' => '开源免费版', 'pro' => '专业版 (Pro)', 'agency' => '代理商版 (Agency)' );
			$tier_key      = isset( $summary['entitlement']['tier'] ) ? (string) $summary['entitlement']['tier'] : 'free';
			$tier_label    = isset( $tier_map[ $tier_key ] ) ? $tier_map[ $tier_key ] : $tier_key;

			Wenpai_Admin_UI::card_open( array( 'attrs' => array( 'id' => 'wpcaptcha-overview-ecosystem' ) ) );
			Wenpai_Admin_UI::section_title( array( 'title' => $white_labeled ? '运行授权与兼容检测' : '文派生态联动' ) );
			if ( ! $white_labeled ) {
				Wenpai_Admin_UI::row( array(
					'icon'  => 'plug',
					'state' => ! empty( $binding['bound'] ) ? 'ok' : '',
					'title' => 'wp-china-yes 站点绑定',
					'desc'  => ! empty( $binding['bound'] ) ? '已共享 wenpai_site_binding 站点身份（Site ID: ' . ( '' !== $binding['site_id'] ? $binding['site_id'] : '已绑定' ) . '）。' : '未检测到 wp-china-yes 站点绑定，可独立运行核心验证功能。',
					'pill'  => array( 'text' => ! empty( $binding['bound'] ) ? '已绑定' : '未绑定', 'state' => ! empty( $binding['bound'] ) ? 'ok' : 'mute' ),
				) );
			}
			Wenpai_Admin_UI::row( array(
				'icon'        => 'link',
				'state'       => 'ok',
				'title'       => $white_labeled ? '当前授权级别' : 'license.wenpai.net 授权级别',
				'desc'        => $white_labeled
					? '当前级别：' . $tier_label . '（离线安全，永不阻断核心验证）。'
					: 'https://license.wenpai.net · 当前级别：' . $tier_label . '（离线安全，永不阻断核心验证）。',
				'desc_is_url' => ! $white_labeled,
				'pill'        => array( 'text' => $tier_label, 'state' => 'ok' ),
			) );
			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => ! empty( $sibling['active'] ) ? 'warn' : 'ok',
				'title' => 'wordyeah-captcha 同源插件检测',
				'desc'  => ! empty( $sibling['active'] ) ? '检测到已启用独立 wordyeah-captcha 插件，当前以无冲突共存模式运行。' : '未检测到冲突插件，由当前插件统一接管核验路由。',
				'pill'  => array( 'text' => ! empty( $sibling['active'] ) ? '兼容共存' : '无冲突', 'state' => ! empty( $sibling['active'] ) ? 'warn' : 'ok' ),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function collect_open_circuits( array $circuits ) {
			$open = array();
			foreach ( $circuits as $id => $cb ) {
				if ( isset( $cb['state'] ) && 'open' === $cb['state'] ) {
					$open[ $id ] = $cb;
				}
			}
			return $open;
		}

		private static function is_primary_unconfigured( array $settings ) {
			$primary = isset( $settings['primary_engine'] ) ? (string) $settings['primary_engine'] : 'wordyeah';
			if ( 'turnstile' === $primary ) {
				return '' === trim( (string) $settings['turnstile_site_key'] );
			}
			if ( 'recaptcha' === $primary ) {
				return '' === trim( (string) $settings['recaptcha_site_key'] );
			}
			return '' === trim( (string) $settings['wordyeah_site_key'] );
		}

		private static function engine_label( $engine_id ) {
			$map = array( 'wordyeah' => '无言验证（WordYeah）', 'turnstile' => 'Cloudflare Turnstile', 'recaptcha' => 'Google reCAPTCHA.net' );
			return isset( $map[ $engine_id ] ) ? $map[ $engine_id ] : $engine_id;
		}

		private static function extract_host( $url, $fallback ) {
			$host = parse_url( $url, PHP_URL_HOST );
			return is_string( $host ) && '' !== $host ? $host : $fallback;
		}
	}
}
