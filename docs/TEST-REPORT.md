# Test Report: WP REST API Toolkit 1.1.0

**Date:** 2026-12-10
**Environment:** Ubuntu 24.04 · PHP 8.3.6 · MariaDB 10.11.14 · WordPress 6.9.12 · PHPUnit 9.6 (wp-phpunit) · Chrome (headless, Playwright)

All results below were **actually executed**. Anything not run is listed under *Not executed*.

## Summary

| Check | Result |
|---|---|
| PHP syntax (`php -l`, all 83 PHP files) | ✅ pass |
| JavaScript syntax (`node --check`, all 23 files) | ✅ pass |
| WordPress Coding Standards (WordPress-Extra + PHPCompatibilityWP 8.1+) | ✅ 0 errors, 0 warnings |
| PHPUnit, single site | ✅ 141 tests, 544 assertions, 0 failures (1 skipped: multisite-only test) |
| PHPUnit, multisite | ✅ 141 tests, 558 assertions, 0 failures |
| Real upgrade 1.0.0 → 1.1.0 on an existing site with data | ✅ new tables and columns created, data kept |
| Live activation on a real WordPress install | ✅ |
| Live HTTP tests (PHP web server + curl) | ✅ |
| Browser click-through (all 19 screens) | ✅ no JavaScript errors, no error messages |
| Mobile layout (390 px viewport) | ✅ no horizontal overflow on Dashboard, Health, Access Control, Request Tester and Monitors |

## Coverage of the requested test areas

| # | Area | How it was tested | Result |
|---|---|---|---|
| 1 | Plugin activation | PHPUnit `Test_Activation` + real `activate_plugin()` | ✅ |
| 2 | Plugin deactivation | PHPUnit + real deactivate (data kept, cron removed) | ✅ |
| 3 | Database table creation | PHPUnit (tables, indexes, utf8mb4) + real install | ✅ |
| 4 | Database upgrades | PHPUnit `test_upgrade_from_older_schema_version`, migration ordering | ✅ |
| 5 | Admin permissions | PHPUnit (capability, subscriber denied on all AJAX, REST `stats` 403) | ✅ |
| 6 | Authentication | PHPUnit + real HTTP (Bearer and X-WPRAT-Key), Application Password over HTTP in the browser | ✅ |
| 7 | Credential creation | PHPUnit (hash-only storage, unique tokens, validation) + UI | ✅ |
| 8 | Credential revocation | PHPUnit (revoke, regenerate, expiry) + AJAX | ✅ |
| 9 | Endpoint discovery | PHPUnit (routes, args, auth classification, observed vs registered, callbacks never executed) + UI | ✅ |
| 10 | GET requests | PHPUnit + UI (200) | ✅ |
| 11 | POST requests | PHPUnit (JSON + form) + UI (201) + real HTTP with read/write key (201) | ✅ |
| 12 | JSON response handling | PHPUnit (JSON, HTML, empty 204, binary, Set-Cookie masking) | ✅ |
| 13 | API logging | PHPUnit + live traffic | ✅ |
| 14 | Log filtering | PHPUnit (method, status, class, route, user, search, slow, dates, SQL-injection strings) + UI | ✅ |
| 15 | CSV export | PHPUnit (columns, formula-injection guard) + real browser download | ✅ |
| 16 | JSON export | PHPUnit | ✅ |
| 17 | Redaction | PHPUnit (headers, nested JSON, form bodies, URLs, JWT, keys, personal fields) | ✅ |
| 18 | AJAX security | PHPUnit (missing or wrong nonce, subscriber, no `nopriv` handlers, per-user saved requests) | ✅ |
| 19 | SSRF protection | PHPUnit (IPv4/IPv6 private ranges, metadata, DNS rebinding, mixed records, ports, schemes, userinfo, allowlist, redirect to internal host, no request sent when blocked) + UI | ✅ |
| 20 | Rate limiting | PHPUnit + live HTTP: 20 bad keys → 401, 21st → 429, public API unaffected | ✅ |
| 21 | Log retention cleanup | PHPUnit (old rows deleted, recent kept, custom days, key expiry) | ✅ |
| 22 | Mobile dashboard layout | Headless Chrome at 390×844, screenshots reviewed | ✅ |

## 1.1 features

| Feature | How it was tested | Result |
|---|---|---|
| Health Score + fixes | PHPUnit (score range, grade, fix applies, unknown fix refused) + browser + shown in Site Health | ✅ |
| Setup wizard | AJAX test (choices applied, unticked ones not) + browser click-through | ✅ |
| Access Control | PHPUnit: off by default, Preview logs but never blocks, Enforce blocks anonymous only, admins never blocked, allowlist and specific rules, input sanitising. Live curl: `/wp/v2/users` → 401 for visitors | ✅ |
| Rate limits | PHPUnit (429 + headers, other routes unaffected, bad rules rejected). Live curl: 3 × 200 then 429 with `Retry-After` | ✅ |
| JWT | PHPUnit: tampered / expired / `alg:none` tokens rejected, refresh hash-only, rotation, reuse refused, revoke-all, login rate limit. Live curl: login, `users/me`, validate, refresh, reuse refused, tampered token 401 | ✅ |
| CORS | PHPUnit (only listed origins). Live preflight: unknown origin gets no `Access-Control-Allow-Origin`, listed origin does. CORS checker in the browser | ✅ |
| Custom fields | PHPUnit: secret-looking and protected (`_…`) keys refused | ✅ |
| Tester: variables, tests, code, runner, compare | Browser: `{{base_url}}` request with 2 checks (2/2 passed), Python snippet, collection runner (2 passed), compare of two history items. AJAX: collection + tests saved, unresolved variable refused by the server | ✅ |
| Postman / OpenAPI import, export | PHPUnit (folders, secrets in headers redacted, `{id}` → `{{id}}`, unsupported file refused) + AJAX import/export/delete | ✅ |
| Uptime monitors | Browser: monitor created, "Check now" → up, 200, uptime 100% | ✅ |
| Alerts | PHPUnit (invalid Slack URL refused, bad emails dropped, cool-down) | ✅ |
| Response cache | PHPUnit (MISS → HIT, cleared on new post, logged-in never cached, excluded routes). Live curl: MISS, HIT, HIT | ✅ |
| API change detector | PHPUnit (no duplicate snapshot, added route detected) + browser | ✅ |
| Interactive docs + public OpenAPI | PHPUnit (401 until published, then 200) + browser | ✅ |
| Webhooks | PHPUnit (HMAC signature correct, TLS verify on, delivery logged; internal / HTTP destinations refused). AJAX: secret returned once, never in the list | ✅ |
| Endpoint builder | PHPUnit (published only, no drafts or password-protected posts, only chosen fields, secret meta refused, duplicate slug refused). Live curl with `X-WP-Total` headers | ✅ |
| AI Abilities | Browser on WordPress 6.9 (3 core abilities listed) + AJAX | ✅ |
| Demo data | PHPUnit `Demo::seed()` | ✅ |

## Bugs found and fixed while building 1.1
1. Saved-request lists for webhooks, snapshots and custom endpoints lost decoded fields (a copy-instead-of-reference loop). Fixed.
2. Protected meta keys starting with `_` could be exposed in the Headless field list. Now refused.
3. Postman import kept secret header values in the parsed result. Now redacted during parsing.
4. Saving cache settings without an exclude list removed the default exclusions. Defaults are now kept.
5. The Health Score showed "Scanned NaN ago" (date format). Fixed.
6. Stat cards on the AI Abilities screen were unstyled. Fixed.

Also verified: uninstall keeps data without the opt-in and removes all tables, options and capabilities with it. Multisite network activation installs tables for new sites.

## Bugs found and fixed during testing
1. A fatal error when `WP_CLI` was defined but the WP-CLI class was not loaded. Commands are now registered only when the class exists.
2. Infinite recursion when a wrong API key was sent (the security log asked for the current user during authentication). Fixed with an authentication-in-progress guard.
3. Failed key attempts were counted twice per request, so lockout triggered at 10 instead of 20. Tokens are now verified once per request.
4. Undefined-index notices when optional fields (`scope`, `body_type`, `mode`, auth `type`) were omitted. Defaults are now applied correctly.
5. Log rows could get the wrong column formats when entry keys arrived in a different order. Formats are now matched by column name.
6. Event labels and user names were missing in list tables (a PHP copy-instead-of-reference bug). Fixed.
7. The security page flagged WordPress core's own namespace index routes as "missing permission_callback". Core discovery routes are now excluded.
8. The response-time chart was invisible when only one day had data. Single points are now drawn as dots.

## Not executed (environment limitations)
- **WP-CLI commands:** the sandbox blocked downloading WP-CLI, so `wp rest-toolkit …` (including the new `demo` command) was syntax-checked and standards-checked but not run. The code behind `demo` (`Demo::seed()`) was tested.
- **WordPress Playground live preview:** the blueprint was written and validated as JSON but cannot run until the plugin is on WordPress.org.
- **Real email, Slack and webhook delivery:** there is no outbound internet here. Delivery was tested with a mocked transport; the browser showed "The hostname could not be resolved" for a real Zapier URL, which is the expected safe failure.
- **MCP Adapter:** not installed on the test site, so only the "not installed" state was seen.
- **ACF:** not installed on the test site; ACF code paths only run when ACF is active.
- **Docker Compose:** no Docker daemon in the build environment. `docker-compose.yml` was written but not started.
- **GitHub Actions:** the workflows were written but not run (nothing was pushed).
- **WordPress Plugin Check:** not run locally (it runs in the `plugin-check.yml` workflow).
- **Real external APIs:** outbound internet is restricted here. External calls were tested with a mocked transport; SSRF blocking was tested for real.

## Remaining known limitations
- Durations measure REST dispatch inside WordPress. Database queries and memory are recorded only when "Query details" is on.
- Monitors, alerts and webhooks run on WP-Cron. On sites with `DISABLE_WP_CRON`, a real cron job must call `wp-cron.php` (the Monitors screen warns about this).
- Webhook signing secrets are stored in the database, because each delivery must be signed with them.
- The rate limiter uses transients. Without a persistent object cache, counters live in the options table, which is fine for typical traffic.
- Behind a reverse proxy, client IPs will all look the same until the `wprat_client_ip` filter is used.
