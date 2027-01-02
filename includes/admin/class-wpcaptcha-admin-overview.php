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
			if ( WPCaptcha_Engine_Manager::is_login_disabled_by_constant() ) {
				Wenpai_Admin_UI::notice( array(
					'level' => 'warn',
					'wrap'  => false,
					'text'  => '当前已通过 wp-config.php 中的 WPCAPTCHA_DISABLE_LOGIN 常量临时跳过登录验证，排查恢复后请及时移除。',
				) );
			}

			$unconfigured = self::is_primary_unconfigured( $engine_manager, $settings );
			if ( ! empty( $open_circuits ) ) {
				self::render_circuit_open_section( $admin, $open_circuits, $settings, $engine_manager );
			} elseif ( $unconfigured ) {
				self::render_empty_section( $admin, $ecosystem );
			} else {
				self::render_normal_section( $admin, $settings, $engine_manager );
			}

			if ( ! $unconfigured || ! empty( $open_circuits ) ) {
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
					'title' => '已熔断：' . self::engine_label( $id ),
					'desc'  => sprintf( '连续失败 %d 次（%s），冷却剩余 %d 秒。', (int) $cb['consecutive_failures'], $reason, (int) $cb['cooldown_remaining_s'] ),
					'pill'  => array( 'text' => '熔断中', 'state' => 'bad' ),
				) );
			}
			$failopen_on = ! empty( $settings['fail_open_l1'] );
			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => $failopen_on ? 'warn' : 'bad',
				'title' => '应急放行保护',
				'tip'   => '上游熔断期间启用本地蜜罐、提交计时与临时校验令牌，在拦截机器人的同时保障正常访客登录与下单。',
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
					array( 'label' => '验证服务', 'href' => $admin->get_tab_url( 'engines' ), 'variant' => 'ghost' ),
				),
			) );
			Wenpai_Admin_UI::card_close();
		}

		private static function render_empty_section( WPCaptcha_Admin $admin, WPCaptcha_Ecosystem $ecosystem ) {
			Wenpai_Admin_UI::card_open();
			Wenpai_Admin_UI::empty_state( array(
				'icon'   => 'shield-check',
				'text'   => '尚未配置验证码站点密钥',
				'meta'   => '未配置密钥期间将自动安全放行，不会锁定登录或评论；在「验证服务」中填写站点公钥与服务端密钥即可开启防护。',
				'action' => array( 'label' => '配置验证服务', 'variant' => 'primary', 'href' => $admin->get_tab_url( 'engines' ) ),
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

		private static function render_normal_section( WPCaptcha_Admin $admin, array $settings, WPCaptcha_Engine_Manager $engine_manager ) {
			$primary      = (string) $settings['primary_engine'];
			$fallback     = isset( $settings['fallback_engine'] ) ? (string) $settings['fallback_engine'] : 'wordyeah';
			$cb_on        = ! array_key_exists( 'circuit_breaker_enabled', $settings ) || ! empty( $settings['circuit_breaker_enabled'] );
			$failopen_on  = ! empty( $settings['fail_open_l1'] );
			$primary_host = self::extract_host( (string) $settings['wordyeah_verify_endpoint'], 'captcha.wenpai.net' );
			$backup_host  = self::extract_host( (string) $settings['wordyeah_fallback_verify_endpoint'], 'captcha.wuyan.org' );

			Wenpai_Admin_UI::card_open( array( 'attrs' => array( 'id' => 'wpcaptcha-overview-status' ) ) );
			Wenpai_Admin_UI::section_title( array( 'title' => '运行状态' ) );
			Wenpai_Admin_UI::row( array(
				'icon_html' => WPCaptcha_Admin::brand_mark_svg(),
				'state'     => 'ok',
				'title'     => '当前验证服务：' . self::engine_label( $primary ),
				'tip'       => 'wordyeah' === $primary
					? '无言验证国内直连加载，无需额外外部代理，内置主备双节点容灾。'
					: ( 'wordyeah' === $fallback
						? '当第三方服务脚本加载超过 3.5 秒时，客户端自动降级至无言验证，防止表单卡死。'
						: '当前仅使用第三方服务，未开启无言验证超时兜底。' ),
				'pill'      => array( 'text' => '运行中', 'state' => 'ok' ),
			) );

			if ( 'wordyeah' === $primary ) {
				Wenpai_Admin_UI::row( array(
					'icon'        => 'server',
					'state'       => 'ok',
					'title'       => '双节点地址',
					'desc'        => $primary_host . ' · ' . $backup_host,
					'desc_is_url' => true,
					'pill'        => array( 'text' => '双活就绪', 'state' => 'ok' ),
				) );
			} elseif ( 'wordyeah' === $fallback ) {
				$wy_engine = $engine_manager->get_engine( 'wordyeah' );
				$wy_ready  = null !== $wy_engine && $wy_engine->is_configured();
				Wenpai_Admin_UI::row( array(
					'icon'        => 'server',
					'state'       => $wy_ready ? 'ok' : 'warn',
					'title'       => '超时兜底节点',
					'desc'        => $wy_ready ? ( $primary_host . ' · ' . $backup_host ) : '已启用无言兜底，但尚未填写无言站点公钥与服务端密钥。',
					'desc_is_url' => $wy_ready,
					'pill'        => array( 'text' => $wy_ready ? '无言兜底就绪' : '兜底待配置', 'state' => $wy_ready ? 'ok' : 'warn' ),
				) );
			} else {
				Wenpai_Admin_UI::row( array(
					'icon'  => 'server',
					'state' => 'warn',
					'title' => '超时兜底策略',
					'desc'  => '当前未开启无言验证兜底，海外验证脚本加载超时将直接拦截或报错。',
					'pill'  => array( 'text' => '兜底未开启', 'state' => 'warn' ),
				) );
			}

			$cb_tip = $cb_on
				? sprintf( '服务端 %d 秒超时熔断（连续失败 %d 次触发，冷却 %d 秒）；开启应急放行后在熔断期间由本地蜜罐、提交计时与临时校验令牌兜底。', (int) $settings['server_timeout_sec'], (int) $settings['circuit_breaker_threshold'], (int) $settings['circuit_breaker_cooldown_sec'] )
				: '服务端熔断保护已关闭；开启应急放行后在上游超时错误时由本地蜜罐、提交计时与临时校验令牌兜底。';

			Wenpai_Admin_UI::row( array(
				'icon'  => 'shield-check',
				'state' => $failopen_on ? 'ok' : 'mute',
				'title' => '熔断与应急放行',
				'tip'   => $cb_tip,
				'pill'  => array( 'text' => $failopen_on ? '应急放行' : '正常防护', 'state' => $failopen_on ? 'ok' : 'mute' ),
			) );
			Wenpai_Admin_UI::card_foot( array(
				'start'   => true,
				'meta'    => '默认验证服务、兜底策略与密钥可在「验证服务」中调整。',
				'actions' => array(
					array( 'label' => '验证服务', 'href' => $admin->get_tab_url( 'engines' ), 'variant' => 'ghost' ),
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
				$feature_title = '站点身份联动与品牌白标';
				$active_desc   = '已共享站点身份绑定，状态汇总与品牌白标已生效。';
				$binding_desc  = ! empty( $binding['bound'] ) ? $active_desc : '绑定站点身份后可同步状态汇总与品牌白标。';
			} else {
				$feature_title = '套件菜单收纳与全套白标';
				$active_desc   = '已联动文派叶子，菜单收纳、诊断汇总与全套白标已生效。';
				$binding_desc  = ! empty( $binding['bound'] ) ? $active_desc : '启用文派叶子后解锁菜单收纳、诊断汇总与全套白标。';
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
					$is_yielding = ! empty( $sibling['yielding'] );
					Wenpai_Admin_UI::row( array(
						'icon'  => 'shield-check',
						'state' => 'warn',
						'title' => '同源验证插件检测',
						'desc'  => ! empty( $sibling['notice'] ) ? (string) $sibling['notice'] : '已检测到独立无言验证插件并自动暂停重叠表单挂载，避免双框冲突。',
						'tip'   => '两款插件同时挂载无言验证会争夺一次性验证票据；如需由本插件统一管理多种验证服务，请在「插件」页停用独立无言验证插件。',
						'pill'  => array( 'text' => $is_yielding ? '已暂停重叠表单' : '共存提醒', 'state' => 'warn' ),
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

		private static function is_primary_unconfigured( WPCaptcha_Engine_Manager $engine_manager, array $settings ) {
			$primary = isset( $settings['primary_engine'] ) ? (string) $settings['primary_engine'] : 'wordyeah';
			$engine  = $engine_manager->get_engine( $primary );
			if ( null !== $engine ) {
				return ! $engine->is_configured();
			}
			return true;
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
