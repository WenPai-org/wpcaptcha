<?php
/**
 * WPCaptcha Admin Help Tab: standard kit help_page() + scoped affiliated_plugins().
 *
 * @package WPCaptcha
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPCAPTCHA_TESTING' ) ) {
	exit;
}

if ( ! class_exists( 'WPCaptcha_Admin_Help' ) ) {

	class WPCaptcha_Admin_Help {

		/**
		 * Render the Help tab using Wenpai_Admin_UI::help_page() and affiliated_plugins().
		 *
		 * @param WPCaptcha_Admin $admin Admin controller.
		 * @return void
		 */
		public static function render( WPCaptcha_Admin $admin ) {
			$ecosystem  = $admin->get_ecosystem();
			$display    = $ecosystem->get_display();
			$whitelabel = ! empty( $display['whitelabel'] );

			Wenpai_Admin_Shell::page_head( '帮助与支持', '查阅配置步骤、灾备说明与脱敏环境信息。' );

			$quick_links = array(
				array(
					'icon'  => 'server',
					'title' => '配置验证服务与密钥',
					'desc'  => '选择默认验证服务并设置超时兜底与熔断阈值',
					'href'  => $admin->get_tab_url( 'engines' ),
				),
				array(
					'icon'  => 'tools',
					'title' => '节点连通性测试',
					'desc'  => '探测主备节点健康状态或重置服务端熔断器',
					'href'  => $admin->get_tab_url( 'tools' ),
				),
			);

			$docs_url = '' !== $display['docs_url'] ? $display['docs_url'] : $display['help_url'];
			if ( '' !== $docs_url ) {
				$quick_links[] = array(
					'icon'     => 'external',
					'title'    => '在线文档',
					'desc'     => '查看完整接入说明、表单集成与接口参考',
					'href'     => method_exists( 'Wenpai_Admin_UI', 'outbound_url' ) && WPCaptcha_Ecosystem::DEFAULT_DOCS_URL === $docs_url ? Wenpai_Admin_UI::outbound_url( $docs_url, WPCaptcha_Admin::PAGE_SLUG, 'help' ) : $docs_url,
					'target'   => '_blank',
					'official' => WPCaptcha_Ecosystem::DEFAULT_DOCS_URL === $docs_url,
				);
			}

			$cli_html = Wenpai_Admin_UI::code_block_html(
				array(
					'lang' => 'bash',
					'code' => "wp wpcaptcha status\nwp wpcaptcha doctor\nwp wpcaptcha reset-circuit\nwp wpcaptcha demo status",
					'copy' => true,
				)
			) . '<p>所有命令行与状态摘要均自动脱敏，不会输出服务端密钥明文。</p>';

			$groups = array(
				array(
					'title' => '快速开始',
					'desc'  => '首次接入按以下顺序完成基础配置。',
					'icon'  => 'flash',
					'open'  => true,
					'steps' => array(
						array(
							'title' => '选择默认验证服务并填写密钥',
							'body'  => '在「验证服务」中填写无言验证站点公钥与服务端密钥，也可切换为 Cloudflare Turnstile 或 Google reCAPTCHA.net。',
						),
						array(
							'title' => '开启需要防护的表单入口',
							'body'  => '在「表单防护」中按站点需求开启登录、注册、找回密码、评论以及 WooCommerce、Contact Form 7、WPForms、Elementor Pro 表单。',
						),
						array(
							'title' => '验证服务器节点连通性',
							'body'  => '在「诊断日志」中点击「探测节点」，确认当前服务器到核验接口响应正常。',
						),
					),
				),
				array(
					'title' => '灾备与防锁死机制',
					'desc'  => '上游抖动或超时时的自动降级与应急放行说明。',
					'icon'  => 'shield-check',
					'open'  => false,
					'steps' => array(
						array(
							'title' => '未配置密钥自动安全放行',
							'body'  => '初次启用尚未填写站点公钥与服务端密钥时，前台表单会自动跳过验证拦截，不会锁定登录或评论入口。',
						),
						array(
							'title' => '客户端 3.5 秒超时兜底',
							'body'  => '当默认验证服务为 Turnstile 或 reCAPTCHA.net 且前台脚本加载超时，会自动切换至无言验证，避免表单卡死。',
						),
						array(
							'title' => '服务端 3 秒熔断保护',
							'body'  => '核验接口连续多次超时后会进入短暂熔断冷却，避免上游异常拖慢 WordPress 登录与结账响应。',
						),
						array(
							'title' => '本地应急放行',
							'body'  => '上游熔断期间，开启应急放行后会启用本地蜜罐、提交计时与临时校验令牌，继续拦截基础机器人并保障正常访客提交。',
						),
						array(
							'title' => '应急登录逃生开关（WPCAPTCHA_DISABLE_LOGIN）',
							'body'  => '如因密钥误填或网络异常需要临时绕过登录页验证，可在站点根目录 wp-config.php 中加入 define( \'WPCAPTCHA_DISABLE_LOGIN\', true ); 即可直接放行登录；恢复正常后请及时移除。',
						),
					),
				),
				array(
					'title' => '常见问题',
					'desc'  => '密钥留空保存、管理员评论免检与配置导出。',
					'icon'  => 'help',
					'open'  => false,
					'steps' => array(
						array(
							'title' => '保存设置时把密钥框留空会清空已有密钥吗？',
							'body'  => '不会。留空保存会原样保留已存储的服务端密钥，后台页面也不会回显明文。',
						),
						array(
							'title' => '已登录管理员发表评论会触发验证码吗？',
							'body'  => '不会。文章评论防护默认只对未登录访客生效。',
						),
						array(
							'title' => '导出的脱敏配置是否包含密钥？',
							'body'  => '不包含。导出前会自动移除全部服务端密钥，可直接用于跨站迁移或问题排查。',
						),
					),
				),
				array(
					'title' => 'WP-CLI 命令',
					'desc'  => '在服务器终端查看状态、执行体检或复位熔断器。',
					'icon'  => 'server',
					'open'  => false,
					'steps' => array(
						array(
							'title'     => '常用命令',
							'body_html' => $cli_html,
						),
					),
				),
			);

			$links = array();
			if ( '' !== $display['feedback_url'] ) {
				$links[] = array(
					'label'    => '提交问题反馈',
					'href'     => $display['feedback_url'],
					'new_tab'  => true,
					'official' => WPCaptcha_Ecosystem::DEFAULT_FEEDBACK_URL === $display['feedback_url'],
				);
			}

			echo '<div class="wenpai-stack">';

			Wenpai_Admin_UI::help_page(
				array(
					'slug'        => WPCaptcha_Admin::PAGE_SLUG,
					'whitelabel'  => $whitelabel,
					'wrap'        => false,
					'quick_links'      => $quick_links,
					'telemetry_opt_in' => class_exists( 'WPCaptcha_Telemetry', false ) ? WPCaptcha_Telemetry::help_page_config( $display ) : array(),
					'faq_title'   => '使用指南与常见问题',
					'groups'      => $groups,
					'links'       => $links,
					'diagnostics' => $ecosystem->build_help_diagnostics(),
				)
			);

			if ( method_exists( 'Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
				Wenpai_Admin_UI::affiliated_plugins(
					array(
						'current_slug'    => WPCaptcha_Admin::PAGE_SLUG,
						'attrs'           => array( 'id' => 'wpcaptcha-affiliated-synergy' ),
						'only'            => array( 'wp-china-yes', 'wpcomments' ),
						'synergies'       => array(
							'wp-china-yes' => '提供文派菜单收纳与品牌白标继承，并在服务页与诊断页统一汇总验证码运行状态。',
							'wpcomments'   => '与评论表单人机防护配合，前端拦截自动化垃圾提交，后台统一管理审核与常用回复。',
						),
						'show_all_drawer' => false,
						'show_partners'   => false,
						'whitelabel'      => $whitelabel,
					)
				);
			}

			echo '</div>';
		}
	}
}
