=== 文派验证 (WPCaptcha) ===
Contributors: wenpai
Tags: captcha, anti-spam, wordyeah, turnstile, recaptcha
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

文派生态多重验证码聚合盾：原生无言 PoW 主验证 + Turnstile/reCAPTCHA.net 3.5 秒自动兜底 + 3 秒熔断 Fail-Open L1 防锁死保护。

== Description ==

**文派验证（WPCaptcha）** 是面向 WordPress 站点的多重验证码聚合防护插件，专为中国大陆与全球混合访问场景设计，在兼顾高拦截率的同时彻底避免验证码服务不可达导致的登录与表单锁死问题。

**WPCaptcha** is a multi-engine WordPress captcha shield built for both China mainland and global traffic. It combines native WordYeah PoW verification with automatic client fallback, server circuit breaking, and Fail-Open L1 protection so legitimate users are never locked out.

= 核心特性 / Key Features =

* **原生无言验证（WordYeah PoW）默认服务**：内置无言验证双节点（`captcha.wenpai.net` 主节点 + `captcha.wuyan.org` 备用节点），零外部第三方域名依赖，开箱即用。
* **Turnstile 与 reCAPTCHA.net 3.5 秒前端自动兜底**：支持 Cloudflare Turnstile 与 Google reCAPTCHA（默认使用官方 `recaptcha.net` 域名，严禁任何第三方反代）。当海外验证脚本在 3.5 秒内无法加载或超时，前端自动无缝切换至无言验证，不中断访客提交。
* **3 秒服务端熔断与 Fail-Open L1 防锁死保护**：上游校验接口超时 3 秒即触发熔断计数，连续异常自动进入冷却期并切换至本地 Fail-Open L1 防线（蜜罐字段 + HMAC 签名最短提交时长校验 + WordPress Nonce），防止管理员与正常访客被锁在站点之外。
* **5 大表单原生集成**：覆盖 WordPress 核心表单（登录、注册、找回密码、评论）、WooCommerce、Contact Form 7、WPForms 与 Elementor Pro Forms，并按需懒加载前端脚本。
* **安全旁路与防锁死逃生机制**：未配置密钥时自动安全放行不锁死登录入口；支持 `WPCAPTCHA_DISABLE_LOGIN` 常量应急绕过登录验证；自动放行 XML-RPC、WP-CLI、WooCommerce Webhooks（`WC_DOING_WEBHOOK`）、Application Passwords 及具备评论审核权限的已登录管理员，并支持 `wpcaptcha_bypass_request` 过滤器自定义扩展。
* **WenPai Admin UI 4.0 后台工作台**：基于 `wenpai-admin-ui` 4.0（v0.19.1）打造的 4 标签页（概览、验证服务、表单防护、诊断日志）控制台，内置当前验证服务节点实时连通性探测、脱敏配置导出、卸载保留开关与前后台白标模式支持。
* **开发者与自动化友好**：提供标准 `PLUGIN-INTEROP.md` PHP 公开接口、`wp wpcaptcha` WP-CLI 命令（`status`、`doctor`、`reset-circuit`）及 WordPress 7.0 Abilities API（`wpcaptcha/get-status`、`wpcaptcha/verify-token`）。

= WenPai Ecosystem Compatibility =

* Reads shared `wp-china-yes` site binding (`wenpai_site_binding`) in read-only mode for white-label branding and offline-safe entitlement caching (1h fresh + 72h grace).
* Coexists cleanly with standalone `wordyeah-captcha` (`wordyeah-captcha-wp`): automatically yields overlapping forms (`login`, `register`, `lostpassword`, `comment`, `woocommerce`, `cf7`, `wpforms`) when both use WordYeah, preventing duplicate widgets and one-time token deadlocks.

== Installation ==

1. 在 WordPress 后台进入「插件 -> 安装插件 -> 上传插件」，上传 `wpcaptcha-1.0.2.zip` 并启用；或将解压后的 `wpcaptcha` 目录上传至 `/wp-content/plugins/`。
2. 进入「文派验证」后台设置页面，在「验证服务」标签页中确认默认验证服务（默认无言验证）与兜底策略，填写站点公钥与服务端密钥。
3. 在「表单防护」标签页中勾选需要保护的表单（WordPress 登录/注册/找回密码/评论、WooCommerce、Contact Form 7、WPForms、Elementor Pro）。
4. 在「诊断日志」标签页点击「探测节点」，确认当前验证服务的节点连通性正常。

== Frequently Asked Questions ==

= 如果 Cloudflare Turnstile 或 Google reCAPTCHA 在国内网络无法加载怎么办？ =

WPCaptcha 默认开启 3.5 秒前端超时自动兜底。当前端验证脚本在设定时间内未就绪时，前端会自动切换为无言验证（WordYeah PoW）；若后端上游接口同样超时，3 秒熔断器将触发 Fail-Open L1 本地防线（蜜罐 + 签名提交时长 + Nonce），确保真实访客与管理员不会被锁死。

= 使用 reCAPTCHA 时会经过第三方反向代理吗？ =

不会。WPCaptcha 仅使用 Google 官方提供的 `recaptcha.net` 域名，绝不引入任何第三方反代服务。

= 忘记密钥或误配置导致无法登录怎么办？ =

未配置站点公钥或服务端密钥时，文派验证会自动跳过前台拦截，不会锁死登录入口。若已配置错误密钥需要临时应急绕过登录页验证，可在站点根目录 `wp-config.php` 中加入 `define( 'WPCAPTCHA_DISABLE_LOGIN', true );`，登录排查恢复后移除即可。

= 卸载插件会删除文派生态的站点绑定信息吗？ =

不会。`uninstall.php` 仅清理 WPCaptcha 自身的设置、统计计数器与熔断缓存，绝不会触碰 `wp-china-yes` 拥有的 `wenpai_site_binding` 选项。若希望保留插件配置，可在「诊断日志」中开启「卸载时保留配置与密钥」（对应 `keep_data_on_uninstall`）。

= 如何通过 WP-CLI 排查故障或重置熔断器？ =

在站点根目录运行以下命令即可（所有输出均自动脱敏，不会泄露密钥明文）：
* `wp wpcaptcha status`
* `wp wpcaptcha doctor`
* `wp wpcaptcha reset-circuit`

== Changelog ==

= 1.0.2 =
* Upgraded bundled dual-kernel `wenpai-admin-ui` (v0.19.1) and `wenpai-plugin-core` (v0.4.5), aligned pure-Chinese plugin header (`文派验证`), and wired `WPCaptcha_Updater` (`UpdaterClient`) and `WPCaptcha_Eco_Guard` (`EcoServiceGuard`).
* Security & Anti-Lockout: fail-open safely when primary engine credentials are unconfigured, added `WPCAPTCHA_DISABLE_LOGIN` emergency escape constant, yielded overlapping forms automatically when standalone `wordyeah-captcha-wp` is active, removed dead `wpcy_passport_auto_issue` toggle, and localized all frontend verification errors into plain Chinese.
* Admin & Diagnostics: dynamic active-engine node probe, honest Overview status for external engines and disabled fallback, real `circuit_breaker_enabled` boolean + aligned 1-10 threshold, frontend white-label propagation (`data-whitelabel` / `data-brand`), single-column Tools layout with `keep_data_on_uninstall` toggle, site-timezone `wp_date()` timestamps, and narrowed frontend guard reset listeners.
* Registered the `wenpai` category for WordPress 6.9+ Core Abilities API compatibility, added whitelist candidate packaging gates, and refreshed `languages/wpcaptcha.pot`.

= 1.0.1 =
* Security: Removed `?wc-api=1` universal query bypass and unverified WooCommerce POST parameter bypasses; added internal per-request verified-flow guard.
* Security: Enforced required `wpcaptcha_ts` and `wpcaptcha_l1_nonce` fields in Fail-Open L1 validation and server-side enforcement of `fallback_engine === 'none'`.
* Fixed frontend widget rendering and asset enqueue pipeline (`.wpcaptcha-box`, `/v1/public/widget.js`, bundled local `wordyeah-challenge.min.js` fallback, and option key alignment).
* Unified admin "Form Protection" (`enabled_forms`) toggles with runtime integrations and preserved all engine/CLI/uninstall keys during option sanitization.
* Fixed Turnstile async `error-callback` fallback, reCAPTCHA v3/v2 and `recaptcha.net` mirror alignment, WordYeah `action` + `inputName`, AJAX form resets, circuit breaker recovery, Multisite option reading, WPForms load order, REST comments, health checks, and release ZIP filtering.

= 1.0.0 =
* Initial commercial release of WPCaptcha.
* Added native WordYeah PoW primary engine with dual WenPai/WuYan endpoints.
* Added Cloudflare Turnstile and Google reCAPTCHA.net engines with 3.5s client-side automatic fallback.
* Added 3s server-side circuit breaker and Fail-Open L1 local defense (honeypot, HMAC-signed timing, WordPress nonce).
* Added 5 form integrations: WordPress Core, WooCommerce, Contact Form 7, WPForms, and Elementor Pro Forms.
* Added WenPai Admin UI 4.0 4-tab workbench, WP-CLI commands, WordPress 7.0 Abilities API, and `PLUGIN-INTEROP.md` contract.

== Upgrade Notice ==

= 1.0.0 =
Initial release of WPCaptcha with native WordYeah PoW, Turnstile/reCAPTCHA.net 3.5s fallback, and Fail-Open L1 protection.
