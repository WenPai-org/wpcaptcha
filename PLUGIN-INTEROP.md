# WPCaptcha Plugin Interoperability Contract (PLUGIN-INTEROP)

Version: `1.0.0`
Plugin Slug: `wpcaptcha`
Text Domain: `wpcaptcha`
Update URI: `https://updates.wenpai.net`

This document defines the stable public integration surface of WPCaptcha (`WenPai-org/wpcaptcha`) for third-party WordPress plugins, themes, WP-CLI automation, WordPress 7.0 Abilities consumers, and sibling WenPai ecosystem plugins.

## 1. Public PHP API

All public functions are defined in `includes/class-wpcaptcha-interop.php` and become operational once `WPCaptcha_Plugin::instance()` boots on `plugins_loaded` (priority `10`).

### `wpcaptcha_is_available(): bool`
Checks whether the WPCaptcha engine manager is booted and ready for inter-plugin calls.

```php
if ( function_exists( 'wpcaptcha_is_available' ) && wpcaptcha_is_available() ) {
    // Safe to render widget or verify tokens.
}
```

### `wpcaptcha_supports( string $capability ): bool`
Probes whether this WPCaptcha build supports a named capability slug (case-insensitive, trimmed).

Registered capability slugs in `1.0.0`:
- `wordyeah`
- `turnstile`
- `recaptcha`
- `dual_fallback`
- `failopen_l1`
- `circuit_breaker`
- `abilities`
- `cli`

### `wpcaptcha_verify_token( string $token, array $context = array() ): true|WP_Error`
Verifies a submitted captcha token through the active engine manager, including client fallback routing, 3-second server circuit breaker, and Fail-Open L1 protection.

- **Return contract**: Strictly returns boolean `true` on verification success or a `WP_Error` instance on failure (never `false`).
- **Parameters**:
  - `$token` (`string`): Challenge response token. If empty, the engine manager extracts the active engine token from `$context['payload']` or `$_POST`.
  - `$context` (`array`, optional):
    - `payload` (`array`): Request payload override (defaults to `$_POST`).
    - `engine` (`string`): Explicit engine override (`wordyeah`, `turnstile`, `recaptcha`).
    - `action` (`string`): Logical form/action name (e.g., `login`, `comment`).
    - `now` (`float`): Optional Unix timestamp for deterministic Fail-Open L1 testing.
- **Common `WP_Error` codes**:
  - `wpcaptcha_not_initialized`
  - `wpcaptcha_unknown_engine`
  - `wpcaptcha_upstream_unavailable` (when `fail_open_l1` is disabled and upstream is unreachable or circuit is open)
  - `wpcaptcha_verification_failed` (or `wpcaptcha_<engine_error_code>`)

```php
$result = wpcaptcha_verify_token( $token, array( 'action' => 'custom_form' ) );
if ( is_wp_error( $result ) ) {
    return $result;
}
```

### `wpcaptcha_render_widget( array $args = array() ): string`
Renders the configured captcha widget HTML wrapped in `.wpcaptcha-container` together with the client fallback flag (`wpcaptcha_fallback_used`) and Fail-Open L1 hidden fields (`wpcaptcha_hp`, `wpcaptcha_ts`, `wpcaptcha_l1_nonce`). Returns an empty string if WPCaptcha is not booted.

- **Optional `$args` keys**:
  - `engine` (`string`): Engine override (`wordyeah`, `turnstile`, `recaptcha`).
  - `now` (`float`): Optional timestamp passed to L1 token signing.

## 2. Hooks and Filters

### Actions

| Hook | Signature | Description |
| :--- | :--- | :--- |
| `wpcaptcha_boot` | `do_action( 'wpcaptcha_boot', WPCaptcha_Plugin $plugin )` | Fires at the end of `WPCaptcha_Plugin::__construct()` after core services, interop runtime, CLI, Abilities, and optional modules are initialized. |
| `wpcaptcha_failopen_passed` | `do_action( 'wpcaptcha_failopen_passed', string $engine_id, string $reason )` | Fires when an upstream transport error or open circuit is allowed through Fail-Open L1 local defense. |

### Filters

| Hook | Signature | Description |
| :--- | :--- | :--- |
| `wpcaptcha_bypass_request` | `apply_filters( 'wpcaptcha_bypass_request', bool $bypass, string $context )` | Controls whether captcha enforcement is bypassed for the current request. Built-in safe bypasses cover `XMLRPC_REQUEST`, `WP_CLI`, `WC_DOING_WEBHOOK`, `$_GET['wc-api']`, REST `wp_login`, Application Passwords, and logged-in users with `moderate_comments` on `wp_comments`. |
| `wpcaptcha_white_label` | `apply_filters( 'wpcaptcha_white_label', bool $enabled, array $binding )` | Overrides the white-label UI flag derived from `wenpai_site_binding`. |
| `wpcaptcha_wpforms_exclude_form` | `apply_filters( 'wpcaptcha_wpforms_exclude_form', bool $exclude, int|string $form_id, array $form_data )` | Excludes a specific WPForms form from WPCaptcha protection. |

## 3. Options Schema and Masked Secrets Policy

### Primary Option: `wpcaptcha_settings`

Sanitized by `WPCaptcha_Options::sanitize()` with the following keys and defaults:

| Key | Type | Default / Bounds |
| :--- | :--- | :--- |
| `primary_engine` | `string` | `'wordyeah'` (`wordyeah`, `turnstile`, `recaptcha`) |
| `fallback_engine` | `string` | `'wordyeah'` (`wordyeah`, `none`) |
| `wordyeah_site_key` | `string` | `''` |
| `wordyeah_secret_key` | `string` | `''` (secret, always masked) |
| `wordyeah_endpoint` | `string` | `'https://captcha.wenpai.net/v1/public/challenge/issue'` |
| `wordyeah_fallback_endpoint` | `string` | `'https://captcha.wuyan.org/v1/public/challenge/issue'` |
| `wordyeah_verify_endpoint` | `string` | `'https://captcha.wenpai.net/v1/siteverify'` |
| `wordyeah_fallback_verify_endpoint` | `string` | `'https://captcha.wuyan.org/v1/siteverify'` |
| `wordyeah_widget_url` | `string` | `'https://captcha.wenpai.net/v1/public/widget.js'` |
| `turnstile_site_key` | `string` | `''` |
| `turnstile_secret_key` | `string` | `''` (secret, always masked) |
| `recaptcha_site_key` | `string` | `''` |
| `recaptcha_secret_key` | `string` | `''` (secret, always masked) |
| `recaptcha_use_cn_mirror` | `bool` | `true` (uses official `recaptcha.net`, never third-party reverse proxies) |
| `recaptcha_min_score` | `float` | `0.5` (`0.0` to `1.0`) |
| `client_timeout_ms` | `int` | `3500` (`1000` to `15000`) |
| `server_timeout_sec` | `int` | `3` (`1` to `10`) |
| `fail_open_l1` | `bool` | `true` |
| `circuit_breaker_enabled` | `bool` | `true` (when `false`, server circuit breaker is disabled) |
| `circuit_breaker_threshold` | `int` | `3` (`1` to `10`) |
| `circuit_breaker_cooldown_sec` | `int` | `60` (`10` to `600`) |
| `enabled_forms` | `array` | `array( 'login', 'register', 'lostpassword', 'comment' )` |
| `keep_data_on_uninstall` | `bool` | Optional flag checked by `uninstall.php`; when truthy, `wpcaptcha_settings` is preserved on plugin deletion. |

### Masked Secrets Policy
- Secret keys (`wordyeah_secret_key`, `turnstile_secret_key`, `recaptcha_secret_key`) are NEVER returned in plaintext by `WPCaptcha_Options::get_public_snapshot()`, `WPCaptcha_Interop::get_status_payload()`, WP-CLI commands, or WP 7.0 Abilities.
- `WPCaptcha_Options::mask_secret()` masks secrets of 8 characters or fewer as `****` and longer secrets as `<first3>******<last2>`, accompanied by boolean `<secret_key>_is_set` flags.
- Admin JSON export (`wpcaptcha_export_settings`) strips secret key fields completely.

### Plugin-Owned Auxiliary Options and Transients
- Options: `wpcaptcha_daily_stats`, `wpcaptcha_failopen_count`, `wpcaptcha_l1_signing_secret`, `wpcaptcha_license_entitlement_cache`
- Transients: `wpcaptcha_cb_wordyeah`, `wpcaptcha_cb_turnstile`, `wpcaptcha_cb_recaptcha`, `wpcaptcha_admin_probe_result`, `wpcaptcha_license_entitlement`, `wpcaptcha_admin_notice_<user_id>`

## 4. WP-CLI Commands

Registered under the `wpcaptcha` namespace (`includes/class-wpcaptcha-cli.php`). All outputs are redacted (zero raw secrets, zero PII).

- `wp wpcaptcha status [--format=<table|json>]`
  Displays active primary/fallback engines, Fail-Open L1 status, client/server timeouts, masked secrets summary, circuit breaker state, and non-PII daily counters.
- `wp wpcaptcha doctor [--skip-network] [--format=<table|json>]`
  Runs diagnostic checks on runtime readiness, primary engine credentials, Fail-Open L1 guard, circuit breaker states, live upstream endpoint reachability (unless `--skip-network` is passed), and sibling plugin detection.
- `wp wpcaptcha reset-circuit [--engine=<wordyeah|turnstile|recaptcha>]`
  Clears server-side circuit breaker transients for a specific engine or for all engines when `--engine` is omitted.

## 5. WordPress 7.0 Abilities API

Registered on `wp_abilities_api_init` when `wp_register_ability()` is available (`includes/class-wpcaptcha-abilities.php`). Both abilities require `current_user_can( 'manage_options' )`.

- `wpcaptcha/get-status`
  - Input: empty object `{}`
  - Output: Redacted status payload from `WPCaptcha_Interop::get_status_payload()` (`available`, `version`, `primary_engine`, `fallback_engine`, `fail_open_l1`, `timeouts`, `engines`, `circuit_breaker`, `daily_stats`, `failopen_count`, `settings`, `ecosystem`).
- `wpcaptcha/verify-token`
  - Input: `{ "token": "<string>", "engine": "<optional>", "action": "<optional>" }` (`token` required)
  - Output: `{ "verified": bool, "error_code": string, "error_message": string }`

## 6. Sibling Coexistence and Ecosystem Binding

### Sibling Plugin: `wordyeah-captcha` (`wordyeah-captcha-wp`)
- WPCaptcha uses dedicated `WPCaptcha_*` class prefixes and `wpcaptcha_*` function/option/transient prefixes to avoid symbol or storage collisions with standalone `wordyeah-captcha` (`wordyeah-captcha-wp`).
- When `WORDYEAH_CAPTCHA_VERSION` is active and WPCaptcha's `primary_engine` is `'wordyeah'`, WPCaptcha automatically yields overlapping forms (`login`, `register`, `lostpassword`, `comment`, `woocommerce`, `cf7`, `wpforms`) to avoid duplicate widgets and one-time `wordyeah_token` deadlocks, while continuing to protect non-overlapping integrations such as Elementor Pro.
- `WPCaptcha_Ecosystem::detect_sibling_wordyeah()` detects active sibling installations via `WORDYEAH_CAPTCHA_VERSION`, `class_exists( 'WordYeah_Captcha', false )`, or `active_plugins` and reports the active coexistence yield status in diagnostics (`wp wpcaptcha doctor`) and admin overview.

### Emergency Login Escape Hatch (`WPCAPTCHA_DISABLE_LOGIN`)
- Defining `define( 'WPCAPTCHA_DISABLE_LOGIN', true );` in `wp-config.php` bypasses login captcha rendering and verification (`wp_login`, `woocommerce_login`) without disabling non-login form protection.
- When the active primary engine has incomplete credentials (`! $engine->is_configured()`), WPCaptcha fails open safely across all forms and surfaces an admin-only setup warning banner.

### Shared `wp-china-yes` Binding (`wenpai_site_binding`)
- WPCaptcha reads the shared `wenpai_site_binding` option (`site_id`, `bound`, `white_label`, `brand_name`) strictly in read-only mode to display WenPai ecosystem binding status and white-label branding.
- Entitlement lookups integrate with `wenpai_has_entitlement( 'wpcaptcha' )` when available and maintain an offline-safe 1-hour transient + 72-hour option grace cache so core captcha protection is never blocked when offline.
- `wenpai_site_binding` is owned by `wp-china-yes`. WPCaptcha NEVER modifies or deletes `wenpai_site_binding`, including during `uninstall.php`.
