# 文派验证（WPCaptcha）代理执行契约

- 仓元唯一真源：`wenpai-plugin.json`（`slug=wpcaptcha` / `channel=wenpai` / `multisite_profile=M1`）。
- 文档链接规则：插件内所有面向用户的文档与帮助链接统一指向 `https://wpcy.com/document`（写作源在 `docs.cocobook.com`，经 `wpdocs` 渲染至 `wpcy.com`）；公开仓 `docs/` 目录仅允许保留 `docs/README.md`。
- 统一验证入口：
  - `bash scripts/gate.sh lint`
  - `bash scripts/gate.sh test`
  - `bash scripts/gate.sh package`
  - `bash scripts/gate.sh verify-all`
- 模块化与目录红线：
  - 单个非第三方业务代码文件严格控制在 `<=500L`。
  - 严禁手工修改 `lib/wenpai-admin-ui/`，保持 `VENDOR_MANIFEST.sha256` 完整一致。
  - 严禁暂存或打包 `vendor/`、`node_modules/`、`.codegraph/`、`__pycache__/`。
  - 严禁在后台或前台渲染钩子中发起同步外部 HTTP 请求；多站点配置读写遵循 `MultisiteOptionStore` 规范。
- 本仓专项红线：所有 WordPress Core Abilities 必须显式声明 `category => 'wenpai'`；卸载脚本严禁修改或删除归属文派叶子的 `wenpai_site_binding`。
