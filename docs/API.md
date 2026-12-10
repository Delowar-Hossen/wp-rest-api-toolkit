# Toolkit REST API & hooks

## Authentication with toolkit keys
Send either header:
```
Authorization: Bearer wprat_<id>_<secret>
X-WPRAT-Key: wprat_<id>_<secret>
```
The request runs as the key's user and is limited by the key's scope and namespaces.

| Response | Meaning |
|---|---|
| 401 `wprat_invalid_key` | Unknown, wrong, revoked or expired key |
| 403 `wprat_scope` | Read-only key attempted a write |
| 403 `wprat_namespace` | Namespace not allowed for this key |
| 429 `wprat_rate_limited` | Too many failed attempts from this client |

## Endpoints

### `GET /wp-json/wprat/v1/whoami`
Requires authentication. Returns the user and how they authenticated.
```json
{ "user_id": 1, "user_login": "admin", "auth_method": "toolkit_key",
  "credential": { "id": 3, "name": "CI", "scope": "read", "expires_at": "2027-06-30 23:59:59" } }
```
`auth_method` is one of `toolkit_key`, `jwt`, `application_password`, `cookie`, `none`.

### `GET /wp-json/wprat/v1/stats?range=today|7d|30d`
Requires `wprat_manage`. Returns summary cards, top endpoints and the status distribution.

### `GET /wp-json/wprat/v1/openapi`
OpenAPI 3.0 spec of every route on the site (cached for an hour). Requires `wprat_manage`, or is public when **Publish the OpenAPI spec** is on.

## JWT authentication (when enabled)

| Endpoint | Body | Returns |
|---|---|---|
| `POST /wprat/v1/auth/token` | `username`, `password` (an application password works too), optional `device` | `access_token`, `refresh_token`, `expires_in`, `refresh_expires_in`, `user_id` |
| `POST /wprat/v1/auth/refresh` | `refresh_token` | A new pair. The old refresh token is revoked (rotation). |
| `POST /wprat/v1/auth/revoke` | `refresh_token` — or no body with a valid token to log out everywhere | `{ "revoked": true }` |
| `GET /wprat/v1/auth/validate` | — (send the access token) | `valid`, `user_id`, `user_login`, `expires_at` |

Send `Authorization: Bearer <access_token>`. Access tokens are HS256 JWTs with `iss` (home URL), `sub`, `iat`, `nbf`, `exp`, `jti` and `ver`. Changing a user's token version (revoke all, or rotating the site secret) invalidates their access tokens immediately. All four routes return `404` while JWT is disabled. Failed logins are rate-limited per IP (`429`).

| Error | Meaning |
|---|---|
| 401 `wprat_jwt_credentials` | Wrong username or password |
| 401 `wprat_jwt_invalid` | Bad signature, expired, not yet valid or revoked token |
| 401 `wprat_jwt_refresh` | Unknown, used, revoked or expired refresh token |

## Access control and rate limits (when enabled)

| Response | Meaning |
|---|---|
| 401 / 403 `wprat_access_denied` | An access rule requires login, a role, an API client or an admin |
| 429 `wprat_rate_limited` | A rate-limit rule was exceeded. Read `Retry-After` (seconds). |

Rate-limited routes return `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset`. Cached responses carry `X-WPRAT-Cache: HIT` or `MISS`.

## Custom endpoints
`GET /wp-json/wprat-custom/v1/{slug}?page=1&per_page=10&search=word` — built in **Endpoint Builder**. Returns only published, non-password-protected content with the fields you chose. `X-WP-Total` and `X-WP-TotalPages` headers are included.

## Outgoing webhooks
Each delivery is a `POST` with a JSON body:
```json
{ "event": "post_published", "site": "https://example.com/", "timestamp": 1760000000, "data": { "id": 12, "title": "…", "link": "…" } }
```
Headers: `X-WPRAT-Event`, `X-WPRAT-Delivery` (UUID) and `X-WPRAT-Signature: sha256=<hex>` — the HMAC-SHA256 of the raw body with your webhook's signing secret. Verify it before trusting the payload:
```php
$expected = 'sha256=' . hash_hmac( 'sha256', file_get_contents( 'php://input' ), $secret );
if ( ! hash_equals( $expected, $_SERVER['HTTP_X_WPRAT_SIGNATURE'] ?? '' ) ) { http_response_code( 401 ); exit; }
```
Events: `post_published`, `post_updated`, `post_deleted` (moved to trash), `user_registered` (no email address), `comment_posted`, `order_status` (WooCommerce). Failed deliveries are retried once after 5 minutes.

## Hooks
| Hook | Type | Purpose |
|---|---|---|
| `wprat_exclude_route` | filter `(bool $excluded, string $route)` | Skip logging for a route |
| `wprat_client_ip` | filter `(string $ip)` | Supply the real client IP behind a trusted proxy |
| `wprat_pre_resolve_host` | filter `(?array $ips, string $host)` | Custom DNS resolution (tests) |
| `wprat_schema_upgraded` | action `(string $from, string $to)` | Runs after a schema migration |

## WP-CLI
See the README for `wp rest-toolkit routes|stats|logs|credentials|docs|db|demo`.
