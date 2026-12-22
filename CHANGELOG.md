# 更新日志（文派验证 WPCaptcha）

## [1.0.2] - 2026-12-22

- 升级内置 `wenpai-admin-ui` v0.16.1 与 `wenpai-plugin-core` v0.1.0，接入 `WPCaptcha_Updater` 与 `WPCaptcha_Eco_Guard`。
- 注册 WordPress 6.9+ Core Abilities `wenpai` 分类，补齐白名单候选包门禁并刷新 `languages/wpcaptcha.pot`。

## [1.0.1] - 2026-11-18

- 移除未授权查询参数绕过路径，强化 Fail-Open L1 时间戳与签名校验，修复多引擎前端异步降级与熔断恢复。
