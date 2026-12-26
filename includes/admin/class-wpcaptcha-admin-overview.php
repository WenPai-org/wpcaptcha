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

			Wenpai_Admin_Shell::page_head( '概览', '查看当前人机核验状态、节点健康与近 7 日核验摘要。' );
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

			if ( ! self::is_primary_unconfigured( $settings ) || ! empty( $open_circuits ) ) {
					self::render_metrics_card( $engine_manager );
				}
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
				'text'  => '服务端熔断器已触发：' . implode( '、', $names ) . '。请在「诊断日志」中检查节点或重置熔断器。',
			) );

			Wenpai_Admin_UI::card_open();
			Wenpai_Admin_UI::section_title( array( 'title' => '异常与熔断详情' ) );
			$timeout = max( 1, (int) ( $settings['server_timeout_sec'] ?? 3 ) );
			foreach ( $open_circuits as $id => $cb ) {
				$raw_reason = '' !== $cb['last_error'] ? (string) $cb['last_error'] : 'upstream_timeout';
				$reason     = WPCaptcha_Admin_Tools::human_transport_error( $raw_reason, $timeout );
				Wenpai_Admin_UI::row( array(
					'icon'  => 'server',
					'state' => 'bad',
					'title' => '熔断引擎：' . self::engine_label( $id ),
					'desc'  => sprintf( '连续失败 %d 次（%s），冷却剩余 %d 秒。', (int) $cb['consecutive_failures'], $reason, (int) $cb['cooldown_remaining_s'] ),
					'pill'  => array( 'text' => '熔断中', 'state' => 'bad' ),
				) );
			}
			$failopen_on = ! empty( $settings['fail_open_l1'] );
			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => $failopen_on ? 'warn' : 'bad',
				'title' => '应急放行保护',
				'tip'   => '上游熔断期间启用本地蜜罐、提交计时与 Nonce 校验，在拦截机器人的同时保障正常访客登录与下单。',
				'desc'  => $failopen_on
					? sprintf( '已开启应急放行，累计保障 %d 次正常访客提交。', $engine_manager->get_failopen_count() )
					: '当前为严格拦截模式，上游熔断期间请求将被拦截。',
				'pill'  => array( 'text' => $failopen_on ? '生效中' : '已关闭', 'state' => $failopen_on ? 'warn' : 'bad' ),
			) );
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '确认网络恢复后可在诊断页提前复位熔断器。',
				'actions' => array(
					array( 'label' => '诊断日志', 'href' => $admin->get_tab_url( 'tools' ), 'variant' => 'primary' ),
					array( 'label' => '验证引擎', 'href' => $admin->get_tab_url( 'engines' ), 'variant' => 'ghost' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_empty_section( WPCaptcha_Admin $admin, WPCaptcha_Ecosystem $ecosystem ) {
			Wenpai_Admin_UI::card_open();
			Wenpai_Admin_UI::empty_state( array(
				'icon'   => 'shield-check',
				'text'   => '尚未配置验证码站点密钥',
				'meta'   => '在「验证引擎」中填写站点公钥与服务端密钥，即可保护 WordPress 表单。',
				'action' => array( 'label' => '配置引擎', 'variant' => 'primary', 'href' => $admin->get_tab_url( 'engines' ) ),
			) );
			Wenpai_Admin_UI::card_close();

			$binding       = $ecosystem->get_site_binding();
			$white_labeled = $ecosystem->is_white_labeled();
			$bound_title   = $white_labeled ? '已检测到站点身份绑定' : '已检测到文派叶子站点绑定';
			$bound_desc    = $white_labeled
				? '站点已接入身份绑定，配置好验证密钥后即可覆盖核心与第三方表单。'
				: '站点已接入文派生态，配置好无言验证密钥后即可覆盖核心与第三方表单。';

			Wenpai_Admin_UI::next( array(
				'icon'    => 'plug',
				'title'   => $binding['bound'] ? $bound_title : '下一步：选择需要防护的表单入口',
				'desc'    => $binding['bound'] ? $bound_desc : '按需开启登录、注册、找回密码、评论及 WooCommerce 等表单防护。',
				'actions' => array( array( 'label' => '表单防护', 'href' => $admin->get_tab_url( 'forms' ), 'variant' => 'secondary' ) ),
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
				'tip'       => 'wordyeah' === $primary
					? '无言验证国内直连加载，无需额外外部代理，内置主备双节点容灾。'
					: '当外部引擎脚本加载超过 3.5 秒时，客户端自动降级至无言验证，防止表单卡死。',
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
				'state' => $failopen_on ? 'ok' : 'mute',
				'title' => '熔断与应急放行',
				'tip'   => sprintf( '服务端 %d 秒超时熔断（连续失败 %d 次触发，冷却 %d 秒）；开启应急放行后在熔断期间由本地蜜罐与计时校验兜底。', (int) $settings['server_timeout_sec'], (int) $settings['circuit_breaker_threshold'], (int) $settings['circuit_breaker_cooldown_sec'] ),
				'pill'  => array( 'text' => $failopen_on ? '应急放行' : '正常防护', 'state' => $failopen_on ? 'ok' : 'mute' ),
			) );
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '主引擎、兜底策略与密钥可在「验证引擎」中调整。',
				'actions' => array(
					array( 'label' => '验证引擎', 'href' => $admin->get_tab_url( 'engines' ), 'variant' => 'ghost' ),
					array( 'label' => '诊断日志', 'href' => $admin->get_tab_url( 'tools' ), 'variant' => 'ghost' ),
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
					array( 'label' => '应急放行', 'value' => number_format( $totals['failopen_passed'] ), 'unit' => '次' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_ecosystem_card( WPCaptcha_Ecosystem $ecosystem ) {
			$summary       = $ecosystem->get_status_summary();
			$binding       = $summary['site_binding'];
			$sibling       = $summary['sibling_plugin'];
			$white_labeled = ! empty( $summary['white_labeled'] );
			$tier_map      = array( 'free' => '开源免费版', 'pro' => '专业版', 'agency' => '代理商版' );
			$tier_key      = isset( $summary['entitlement']['tier'] ) ? (string) $summary['entitlement']['tier'] : 'free';
			$tier_label    = isset( $tier_map[ $tier_key ] ) ? $tier_map[ $tier_key ] : $tier_key;

			if ( $white_labeled ) {
				$feature_title = '站点通行证免密签发与品牌白标';
				$active_desc   = '已共享站点通行证，免密签发与白标已就绪。';
				$binding_desc  = ! empty( $binding['bound'] ) ? $active_desc : '绑定站点通行证后解锁免密签发与品牌白标。';
			} else {
				$feature_title = '通行证免密签发与全套白标';
				$active_desc   = '已联动文派叶子，免密签发与白标已就绪。';
				$binding_desc  = ! empty( $binding['bound'] ) ? $active_desc : '启用文派叶子后解锁免密签发与全套白标。';
			}

			$items = array(
				array(
					'requires_plugin'     => 'wp-china-yes',
					'feature_title'       => $feature_title,
					'feature_desc'        => $binding_desc,
					'active_desc'         => $active_desc,
					'active_status_label' => '已联动',
					'manage_label'        => '打开设置',
					'whitelabel'          => $white_labeled,
				),
			);

			if ( method_exists( 'Wenpai_Admin_UI', 'ecosystem_card' ) ) {
				Wenpai_Admin_UI::ecosystem_card(
					$items,
					array(
						'title'      => $white_labeled ? '运行兼容与联动' : '生态联动',
						'whitelabel' => $white_labeled,
						'slug'       => WPCaptcha_Admin::PAGE_SLUG,
						'attrs'      => array( 'id' => 'wpcaptcha-overview-ecosystem' ),
					)
				);
			} else {
				Wenpai_Admin_UI::card_open( array( 'title' => $white_labeled ? '运行兼容与联动' : '生态联动', 'tile' => false, 'attrs' => array( 'id' => 'wpcaptcha-overview-ecosystem' ) ) );
				Wenpai_Admin_UI::unlock_gate( $items[0] );
				Wenpai_Admin_UI::card_close();
			}

			if ( 'free' !== $tier_key || ! empty( $sibling['active'] ) ) {
				Wenpai_Admin_UI::card_open( array( 'title' => '运行兼容状态', 'tile' => false ) );
				if ( 'free' !== $tier_key ) {
					Wenpai_Admin_UI::row( array(
						'icon'  => 'shield-check',
						'state' => 'ok',
						'title' => '商业授权状态',
						'desc'  => '离线安全，不阻断核心验证。',
						'pill'  => array( 'text' => $tier_label, 'state' => 'ok' ),
					) );
				}
				if ( ! empty( $sibling['active'] ) ) {
					Wenpai_Admin_UI::row( array(
						'icon'  => 'shield-check',
						'state' => 'warn',
						'title' => '同源验证插件检测',
						'desc'  => '检测到已启用独立无言验证插件，当前以无冲突兼容模式运行。',
						'pill'  => array( 'text' => '兼容共存', 'state' => 'warn' ),
					) );
				}
				Wenpai_Admin_UI::card_close();
			}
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
			$map = array( 'wordyeah' => '无言验证', 'turnstile' => 'Cloudflare Turnstile', 'recaptcha' => 'Google reCAPTCHA.net' );
			return isset( $map[ $engine_id ] ) ? $map[ $engine_id ] : $engine_id;
		}

		private static function extract_host( $url, $fallback ) {
			$host = parse_url( $url, PHP_URL_HOST );
			return is_string( $host ) && '' !== $host ? $host : $fallback;
		}
	}
}
