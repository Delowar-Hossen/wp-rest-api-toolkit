# Database

The schema reference is [`database/schema.sql`](../database/schema.sql). At runtime the tables are created from `WPRAT\Database::schema()` with `dbDelta()`.

| Table | Rows | Key indexes |
|---|---|---|
| `wprat_api_logs` | one per logged request | `created_at`, `(route, created_at)`, `(status_code, created_at)`, `method`, `user_id`, `namespace`, `request_id` |
| `wprat_credentials` | one per API key | `UNIQUE key_id`, `status`, `user_id` |
| `wprat_saved_requests` | saved tester requests (with `collection`, `sort_order`, `tests`) | `user_id`, `(user_id, collection)`, `updated_at` |
| `wprat_inspections` | opt-in inspection records | `log_id`, `request_id`, `created_at`, `status_code` |
| `wprat_security_events` | security + audit events | `(event_type, created_at)`, `created_at`, `ip_hash`, `severity` |
| `wprat_jwt_tokens` | JWT refresh tokens (HMAC hash only) | `UNIQUE token_hash`, `user_id`, `expires_at` |
| `wprat_monitors` | uptime monitors | `(enabled, next_check_at)` |
| `wprat_monitor_checks` | one per monitor check | `(monitor_id, created_at)`, `created_at` |
| `wprat_route_snapshots` | API change detector snapshots (last 100) | `created_at` |
| `wprat_webhooks` | outgoing webhooks | `(event, enabled)` |
| `wprat_webhook_deliveries` | one per delivery (no payloads) | `(webhook_id, created_at)`, `created_at` |
| `wprat_custom_endpoints` | endpoint builder definitions | `UNIQUE slug` |

Schema 1.1.0 also added `db_queries`, `memory_kb` and `cache_hit` to `wprat_api_logs`.

Notes:
- All timestamps are **UTC**.
- There are no foreign-key constraints (WordPress convention). `inspections.log_id` is a logical link.
- Aggregations (dashboard, performance) run as `GROUP BY` queries limited to the selected date range. Exports use keyset pagination (`id < last`) in batches of 1,000, so memory use stays constant.

## Versioning & migrations
- The installed version is stored in the `wprat_db_version` option, and the code version in `WPRAT_DB_VERSION`.
- On every load, `Migration::maybe_upgrade()` compares the two (a single cached option read). When an upgrade is due, it takes a short transient lock, runs `dbDelta()`, then runs each `database/migrations/X-Y-Z.php` file newer than the installed version, in order.
- To add a migration, bump `WPRAT_DB_VERSION`, update `Database::schema()` and `schema.sql`, and add `database/migrations/1-1-0.php` returning a callable.

## Retention
`wprat_daily_cleanup` deletes logs, inspections, security events, monitor checks and webhook deliveries older than the retention setting (7/15/30/60/90/custom days) in batches of 5,000, removes expired or revoked JWT refresh tokens, and marks expired keys as `expired`.
