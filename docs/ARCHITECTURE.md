# Architecture

```
wp-rest-api-toolkit.php        Bootstrap: constants, PHP check, autoloader, (de)activation hooks
uninstall.php                  Opt-in data removal (multisite aware)
includes/
  class-autoloader.php         WPRAT\Foo_Bar → includes/class-foo-bar.php
  class-plugin.php             Wires everything on plugins_loaded
  class-activator.php          Install per site / network
  class-deactivator.php        Unschedules cron (keeps data)
  class-database.php           Table names, dbDelta schema, status
  class-migration.php          Versioned migrations (database/migrations/1-0-0.php …)
  class-capabilities.php       wprat_manage capability
  class-security.php           SSRF validation, IP ranges, DNS, rate limiter, IP privacy
  class-logger.php             rest_pre_dispatch / rest_post_dispatch → logs, inspection, security
  class-rest-api.php           wprat/v1/whoami, wprat/v1/stats, wprat/v1/openapi
  class-cron.php               Daily retention cleanup + credential expiry
  class-demo.php               Demo data (Playground, `wp rest-toolkit demo`)
  Admin/                       Menu, Assets (only on toolkit pages), Notices, Ajax router
  Modules/                     One class per feature (service methods + AJAX handlers)
  Helpers/                     Redactor, Validator, Sanitizer
  CLI/class-commands.php       wp rest-toolkit …
templates/admin/*.php          One template per screen
templates/components/*.php     Layout shell, range filter
assets/css                     components.css (design system), admin.css (layout), dashboard.css (charts)
assets/js                      admin.js (UI library), charts.js (SVG charts), one script per screen
```

## Request flow (live traffic)
1. `determine_current_user` (priority 25): `Auth_Manager` checks for a toolkit key, but only on REST requests and only if no one is authenticated yet. Each token is verified once per request.
2. `rest_authentication_errors`: a failed key surfaces as 401 or 429.
   `Jwt` (priority 26/91, only when enabled) does the same for Bearer JWTs.
3. `rest_pre_dispatch`: priority 0 `Logger` start; 5 `Auth_Manager` key scope; 6 `Access_Control` rules; 7 rate limits; 20 `Cache` (serve a cached anonymous GET).
4. `rest_post_dispatch` (last): `Logger` writes the log row (sampled; errors always kept), the optional inspection and security observations. It never modifies the response and catches all its own errors.

## 1.1 modules
| Module | Runtime hooks | Notes |
|---|---|---|
| `Health` | `site_status_tests` | Weighted checks + one-click fixes |
| `Onboarding` | `admin_notices` | Activation notice, wizard, review prompt |
| `Access_Control` | `rest_pre_dispatch` 6/7, `rest_post_dispatch` | Options `wprat_access`, `wprat_rate_limits` |
| `Jwt` | `determine_current_user`, `rest_authentication_errors`, `rest_api_init` | Table `wprat_jwt_tokens` |
| `Headless` | `register_post_type_args`, `register_taxonomy_args`, `rest_api_init`, CORS | Option `wprat_headless` |
| `Collections` | AJAX only | Postman/OpenAPI import + export; environments are browser-only |
| `Monitors` | cron `wprat_run_monitors` (5 min) | Tables `wprat_monitors`, `wprat_monitor_checks` |
| `Alerts` | cron hourly + weekly | Email / Slack / webhook with cool-down |
| `Cache` | `rest_pre_dispatch` 20, `rest_post_dispatch` 50, content hooks | Transients + version option |
| `Change_Detector` | upgrader/plugin/theme hooks, daily cron | Table `wprat_route_snapshots` |
| `Webhooks` | post/user/comment/Woo hooks, cron `wprat_deliver_webhook` | Tables `wprat_webhooks`, `wprat_webhook_deliveries` |
| `Endpoint_Builder` | `rest_api_init` | Table `wprat_custom_endpoints` |
| `Abilities` | AJAX only | `wp_get_abilities()` (WP 6.9+) |

## Separation of concerns (by design)
- **Testing** (Request_Tester) produces log rows with `source = tester`.
- **Logging** (Logger, Api_Logs) stores metadata only and is on by default.
- **Inspection** (Request_Inspector) stores redacted detail, is opt-in, and bodies are a second opt-in.

## Tester transports
- **In-process**: `rest_do_request()` for this site's REST API, as the current user or as an anonymous visitor. There is no network and no SSRF surface.
- **HTTP**: the WordPress HTTP API, for Application Passwords and keys against this site, and for external APIs when the policy allows them. See SECURITY.md.

## Admin UI
Server-rendered shells plus jQuery AJAX. Every handler is registered through `Admin\Ajax::add()`, so nonce and capability checks cannot be forgotten. Charts are dependency-free SVG, so no external scripts are loaded.

## Extending
Filters: `wprat_exclude_route`, `wprat_client_ip` (for trusted proxies) and `wprat_pre_resolve_host`. Action: `wprat_schema_upgraded`.
