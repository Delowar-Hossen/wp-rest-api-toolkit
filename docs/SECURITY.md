# Security design

## Access control
- One capability, `wprat_manage` (Administrators by default; super admins on multisite).
- Every AJAX action is `wp_ajax_wprat_*` only (no `nopriv`) and goes through `Admin\Ajax::add()`, which runs `check_ajax_referer( 'wprat_admin' )` and the capability check. Exports use `admin-post.php` with their own nonce and capability check.
- Saved requests and history belong to each user.
- API keys can only be issued for yourself or for users you can `edit_user`, which prevents privilege escalation.
- Own REST routes: `wprat/v1/whoami` requires a logged-in user, `wprat/v1/stats` requires `wprat_manage`, and `wprat/v1/openapi` requires `wprat_manage` unless the admin publishes it (it lists routes only, the same as the public REST index).

## Toolkit API keys
- Format: `wprat_{16-char id}_{40-char secret}`, alphanumeric from `random_int()` (about 238 bits for the secret).
- Storage: `HMAC-SHA256(secret, wp_salt('auth'))`. A keyed hash is appropriate for high-entropy random tokens, and a database leak alone is not enough to verify guesses. Rotating the auth salt invalidates all keys.
- Verification uses `hash_equals()` and compares against a dummy hash when the id is unknown, which keeps timing uniform.
- The key is shown once. It never appears in the list, logs, history or exports.
- Scopes: `read` allows GET/HEAD/OPTIONS only. Namespace allowlist. Expiry. Revoke. Regenerate (the old token dies immediately).
- Brute-force protection: failed attempts are counted per IP (keyed hash), once per request. After the limit (default 20 per 15 minutes) that client gets HTTP 429.
- Application Passwords and cookie authentication are **not** re-implemented. The toolkit uses `WP_Application_Passwords` and core's nonce handling.

## SSRF protection (Request Tester)
- This site's REST API is tested **in-process** by default. Loopback HTTP is allowed only for URLs under this site's REST prefix.
- External hosts are **disabled** by default. They can be enabled for an allowlist (`*.example.com` supported) or for any public host.
- Only `http`/`https` are allowed. Credentials in URLs are rejected. Ports are limited to 80, 443, 8080 and 8443. HTTPS is required unless HTTP is explicitly allowed.
- Hostnames like `localhost`, `*.local`, `*.internal` and the metadata hostnames are rejected.
- **All** A/AAAA records must be public. Blocked ranges: 0/8, 10/8, 100.64/10, 127/8, 169.254/16 (cloud metadata), 172.16/12, 192.0.0/24, 192.0.2/24, 192.88.99/24, 192.168/16, 198.18/15, 198.51.100/24, 203.0.113/24, multicast, reserved, ::, ::1, IPv4-mapped, 64:ff9b::/96, fc00::/7, fe80::/10, fec0::/10, ff00::/8.
- DNS is **pinned** with `CURLOPT_RESOLVE` to the validated IP, which defeats DNS rebinding.
- Redirects are followed manually (at most 3). Every hop is re-validated, and Authorization and key headers are dropped on cross-host hops.
- `sslverify` is always true. Timeouts and `limit_response_size` come from Settings. There is a rate limit per user (default 30 per minute).
- The admin's login cookie is **never** sent over HTTP.

## Privacy & redaction
- Activity logs store metadata only: method, route, status, timing, size, user id and a redacted error message.
- Inspection is opt-in. Body capture is a second opt-in, size-limited (4 KB by default) and redacted.
- Redaction matches key names case- and separator-insensitively: authorization, cookie, password, secret, token, api key, nonce, client secret, card numbers and more, plus personal fields (email, phone, address, names). The list can be extended but not reduced. Free text is scrubbed for Bearer/Basic values, JWTs, toolkit keys and URL userinfo.
- IPs are stored anonymised (`wp_privacy_anonymize_ip`) and as an HMAC for correlation. Only `REMOTE_ADDR` is trusted. Sites behind a proxy can use the `wprat_client_ip` filter.
- CSV exports neutralise spreadsheet formula injection.

## JWT (opt-in)
- HS256 only; `alg` must be `HS256` (`none` and other algorithms are rejected). The signing key is `HMAC-SHA256(site secret, wp_salt('auth'))`; the 256-bit site secret lives in an autoload-off option and can be rotated (logs out every app).
- Claims checked: signature (constant time), `iss` = home URL, `exp`, `nbf`, and `ver` against a per-user counter, so "revoke all" works immediately for access tokens.
- Refresh tokens are 64 random characters, stored only as `HMAC-SHA256(token, wp_salt('auth'))`, and **rotate** on every refresh (reuse is rejected). Expired and revoked rows are cleaned up daily.
- Failed logins are rate-limited per IP with the same limit as API keys and recorded as security events. `wp_authenticate()` is used, so login-protection plugins still apply.
- The JWT routes return 404 and no authentication hook runs while JWT is disabled.

## Access control & rate limits (opt-in)
- Off by default. **Preview** mode only records `access_preview` events (at most once per route and method per hour).
- Users with `manage_options` or `wprat_manage` are never blocked or rate-limited, so an admin cannot lock themselves out. `OPTIONS` (CORS preflight) is never blocked.
- The "require login" preset keeps an allowlist (oEmbed, JWT login, Contact Form 7, WooCommerce Store API, custom endpoints) and shows the impact on real visitor traffic before it is enforced.
- Rate-limit counters use transients keyed by an IP HMAC, key id or user id.

## CORS & headless (opt-in)
- Only exact allowlisted origins are echoed; `*` with credentials is refused by the UI and flagged by the Health Score. `Vary: Origin` is always sent.
- Exposed custom fields are read-only. Protected keys (starting with `_`) and keys matching the redaction list (password, token, key, secret…) are refused at save time and again at output time.

## Outgoing requests (monitors, alerts, webhooks)
- Monitors use the Request Tester transport and policy (in-process for this site; external hosts only when allowed).
- Alert and webhook destinations must be public HTTPS URLs (`validate_destination()`): internal hostnames, private/reserved IPs and unusual ports are rejected, DNS is pinned, redirects are not followed and TLS is verified. Slack URLs must be `hooks.slack.com`.
- Webhook payloads contain public data only (no email addresses). Each webhook has its own signing secret (`whsec_…`), shown once in the UI and never returned by the list endpoint. It is kept in the database because it is needed to sign each delivery.
- Delivery logs store status, time and error only — never payloads or responses.

## Response cache (opt-in)
- Only `GET` requests from **anonymous** visitors with no Authorization, key, nonce or cookie header, `context=view`, are cached, so private data is never stored or served to someone else. `Set-Cookie` is never cached.
- Access rules and rate limits run before the cache. Any content change bumps a version number, which invalidates every cached response.

## Endpoint builder & AI abilities
- Custom endpoints are read-only and return only `publish` content without a password. Sensitive and protected meta keys are refused.
- Abilities run as the current admin through the ability's own `execute()` and permission check; destructive abilities need an extra confirmation; output is redacted.

## Safety for production sites
- The logger never changes responses and swallows its own errors.
- Sampling (errors are always kept), route exclusions and per-feature toggles keep overhead low.
- The security monitor **never** blocks requests or disables endpoints. Blocking happens only through access rules or rate limits that an administrator turns on.
- Deactivation never deletes data. Uninstall deletes data only when the site opted in.
