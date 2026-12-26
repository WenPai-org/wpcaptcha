<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派验证（WPCaptcha）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派验证（WPCaptcha）

文派验证（[wpcy.com/captcha](https://wpcy.com/captcha)）是面向 WordPress 的多源人机验证聚合盾，为登录表单、用户注册表单、找回密码表单、评论表单以及 WooCommerce、Contact Form 7、WPForms 与 Elementor Pro 提供可靠的反垃圾与防锁死保护。

## 核心能力

- **原生无言验证（WordYeah）主引擎**：内置主备双节点（`captcha.wenpai.net` / `captcha.wuyan.org`），国内直连加载。
- **多源容灾与 3.5 秒超时兜底**：支持 Cloudflare Turnstile 与 Google reCAPTCHA.net；海外脚本加载超时自动切换至无言验证。
- **防锁死与逃生机制**：未配置密钥时自动安全放行不锁死登录入口；支持 `WPCAPTCHA_DISABLE_LOGIN` 常量应急跳过登录验证；上游异常触发 3 秒熔断与本地应急放行保护。
- **独立插件共存让权**：检测到独立无言验证插件并同用无言主引擎时，自动暂停重叠表单挂载，避免双框冲突。
- **文派多站点与白标**：支持 M1 全网默认与字段锁项，后台基于 `wenpai-admin-ui` v0.19.1 构建，前后台全面支持品牌白标。

## 文档与支持

- 产品主页：[https://wpcy.com/captcha](https://wpcy.com/captcha)
- 使用文档：[https://wpcy.com/document](https://wpcy.com/document)
- 社区支持：[https://meta.cyberforums.com/new-topic?category_id=2&tags=wpcaptcha](https://meta.cyberforums.com/new-topic?category_id=2&tags=wpcaptcha)
