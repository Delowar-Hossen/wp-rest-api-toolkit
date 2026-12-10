# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.1.0] - 2026-12-10

### Added
- API Health Score (weighted checks, A–F grade, one-click fixes, Site Health test) and a setup wizard.
- Access Control: hide user listing, require authentication with an allowlist, per-route rules (public, logged-in, roles, API clients, admins), Preview and Enforce modes, impact preview from real traffic.
- Rate limits per IP, API key or user with `429`, `Retry-After` and `X-RateLimit-*` headers.
- JWT authentication: token, refresh (rotation), revoke and validate endpoints, session list, secret rotation.
- Headless & CORS: CORS manager and checker, expose CPTs/taxonomies, custom fields and ACF fields.
- Request Tester: collections/folders, environments with variables (browser-only), tests, collection runner, Postman v2.1 and OpenAPI 3 import, Postman export, code snippets, response compare.
- Uptime monitors with history, uptime percentages and sparklines.
- Alerts by email, Slack or webhook; weekly report.
- Response cache for anonymous GET requests with per-route TTLs and automatic invalidation.
- API change detector (route snapshots and diffs).
- Interactive API docs with "Try it" and an optional public `/wprat/v1/openapi` endpoint.
- Outgoing webhooks with HMAC signatures, background delivery, retry and delivery log.
- No-code endpoint builder (`/wprat-custom/v1/{slug}`).
- AI Abilities explorer (WordPress 6.9 Abilities API, MCP Adapter detection).
- Query details (database queries, memory) per logged request.
- `wp rest-toolkit demo` and a WordPress Playground blueprint.

### Changed
- Admin navigation grouped into Build & test, Secure, Monitor and Automate.
- Database schema 1.1.0: seven new tables and new columns on logs and saved requests (migrated automatically).

## [1.0.0] - 2026-12-10

### Added
- Dashboard with real-data metrics and charts (activity, success vs failure, latency trend, status distribution, top endpoints).
- Request Tester: in-process and HTTP transports, all common body types, saved requests, history, response viewer.
- Endpoint Explorer with registered vs observed routes, arguments, permission callback descriptions and schema loading.
- Authentication Manager: toolkit API keys (scopes, namespaces, expiry, revoke, regenerate) plus Application Password management via core.
- Opt-in Request Inspector with redaction.
- Activity Logs with filters, bulk delete and streamed CSV/JSON export.
- Performance monitoring (avg, p50, p95, slow and failing endpoints).
- Security monitor with exposure checks and recommendations.
- OpenAPI 3.0 and Markdown documentation generator.
- WP-CLI commands (`wp rest-toolkit …`).
- Multisite support, schema migrations, WP-Cron retention cleanup, opt-in uninstall cleanup.
