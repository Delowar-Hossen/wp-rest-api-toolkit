<div align="center">

<img src=".wordpress-org/icon-256x256.png" alt="WP REST API Toolkit logo" width="112" height="112">

# WP REST API Toolkit

**Test, explore, secure, log and monitor the WordPress REST API, right inside wp-admin.**

[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2%2B-blue.svg)](LICENSE)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4.svg)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759b.svg)
![Multisite](https://img.shields.io/badge/Multisite-supported-0ea5e9.svg)
![WPCS](https://img.shields.io/badge/code%20style-WPCS-16a34a.svg)

<!-- After publishing on GitHub, replace OWNER and uncomment the live CI badges:
[![PHP Tests](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/php-tests.yml/badge.svg)](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/php-tests.yml)
[![Coding Standards](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/phpcs.yml/badge.svg)](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/phpcs.yml)
[![Plugin Check](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/OWNER/wp-rest-api-toolkit/actions/workflows/plugin-check.yml)
-->

![WP REST API Toolkit banner](.wordpress-org/banner-1544x500.png)

[Features](#features) · [Quick start](#quick-start) · [Usage](#usage) · [WP-CLI](#wp-cli) · [Security](#security--privacy) · [Development](#development) · [FAQ](#faq)

</div>

---

## Why?

Debugging a WordPress REST API integration usually means jumping between Postman, `debug.log`, phpMyAdmin and guesswork. **WP REST API Toolkit** puts all of it in one place inside WordPress:

- send requests and read the responses,
- see every registered endpoint,
- issue scoped, expiring API keys,
- read real request logs,
- spot slow or failing endpoints and suspicious traffic,
- and export OpenAPI documentation for your whole site.

It's built for **WordPress developers, agencies, plugin authors and API integrators** (headless front ends, mobile apps, Zapier/Make, internal tools).

## Features

| Module | Highlights |
|---|---|
| 🧪 **Request Tester** | Postman-style client for GET/POST/PUT/PATCH/DELETE. Params, headers, and JSON / form / multipart / raw bodies. Auth as yourself, anonymous, Application Password, API key, Bearer or Basic. Pretty/raw/header views, copy and download, saved requests, history, and plain-language status explanations. |
| 🧭 **Endpoint Explorer** | Every registered route with methods, namespace, arguments, required params and permission details. Search and filters. One-click "Try it". Schema loading. Routes **observed in logs** are shown separately from routes that are only **registered**. |
| 🔐 **Authentication** | Toolkit API keys with read-only or read-write scope, namespace limits, expiry, revoke, regenerate and last-used time. Manage your **WordPress Application Passwords** (via core). Authentication status checks. |
| 📜 **Activity Logs** | Searchable, filterable log of every REST request. Single, bulk and filtered delete. Streamed **CSV / JSON export**. Automatic retention. |
| 🔎 **Request Inspector** | **Opt-in**, redacted capture of headers, query parameters, response headers and errors. Body capture is a second opt-in. |
| 📊 **Dashboard** | Totals, success rate, average response time, today and this week, top endpoints, recent errors, status distribution and charts. Today / 7 days / 30 days / custom range. |
| ⚡ **Performance** | Avg, p50, p95 and max response times. Slow requests, failing endpoints and a per-endpoint breakdown. |
| 🛡️ **Security** | Auth failures, invalid keys, repeated failures, route probing, error spikes, anonymous user listing and missing permission callbacks, with recommendations. **Never blocks anything.** |
| 📘 **API Docs** | Generate an **OpenAPI 3.0** spec (Postman, Insomnia, Swagger UI) or a **Markdown** reference for the namespaces you choose. |
| ⚙️ **Settings** | Every feature can be switched on or off. Retention, thresholds, the redaction list and the external API policy. Import, export and reset. |
| 💻 **WP-CLI** | `wp rest-toolkit routes · stats · logs · credentials · docs · db · demo` |
| 🌐 **Multisite** | Per-site data. Network activation sets up every site, including new ones. |

### New in 1.1

| Feature | Highlights |
|---|---|
| ❤️ **API Health Score** | One A–F grade with weighted checks and **one-click fixes**, also shown in *Tools → Site Health*. One-minute **setup wizard**. |
| 🔒 **Access Control** | Hide `/wp/v2/users`, require login for the API (with an allowlist), or per-route rules: everyone, logged-in, roles, API clients or admins. **Preview mode** logs what would be blocked; impact preview from real traffic. Admins are never blocked. |
| ⏱️ **Rate limits** | Per IP, API key or user, per minute/hour/day, with `429`, `Retry-After` and `X-RateLimit-*` headers. |
| 🎟️ **JWT authentication** | `POST /wprat/v1/auth/token`, refresh-token **rotation**, revoke, validate, session list and secret rotation. HS256, hashed refresh tokens. |
| 🌍 **Headless & CORS** | Origin allowlist, methods, headers, credentials and max-age. **CORS checker** that explains failures. Expose hidden CPTs/taxonomies, custom fields and ACF fields (read-only, secrets refused). |
| 🧪 **Tester 2.0** | Collections and folders, **environments** with `{{variables}}` (kept in your browser), **tests**, **collection runner**, Postman v2.1 + OpenAPI 3 import, Postman export, **code snippets** (cURL, fetch, axios, PHP, Python) and **response compare**. |
| 📡 **Uptime monitors** | 5–60 minute checks on status, speed and content; down after 2 failures; uptime %, sparkline and history. |
| 🔔 **Alerts** | Email, Slack or webhook for error spikes, attacks, monitors, slowness and removed routes. Cool-down and **weekly report**. |
| 🚀 **Response cache** | Caches anonymous GET responses only; auto-invalidated on content changes; per-route TTLs; hit-rate stats. |
| 🧬 **API change detector** | Snapshots routes after updates and daily; shows added/removed/changed routes, methods and params. |
| 📖 **Interactive docs** | Browse every endpoint with parameters and **Try it**; optional public `GET /wprat/v1/openapi`. |
| 🔁 **Outgoing webhooks** | Post published/updated/trashed, user registered, comment, WooCommerce order status. Background delivery, HMAC `X-WPRAT-Signature`, retry and delivery log. |
| 🧱 **Endpoint builder** | No-code read-only endpoints at `/wprat-custom/v1/{slug}` with chosen fields, filters and access. |
| 🤖 **AI Abilities** | Explore WordPress 6.9 Abilities and MCP Adapter endpoints, see what AI agents can reach, and run abilities. |
| 🗄️ **Query details** | Database queries and memory per request in the logs. |

## Screenshots

| Dashboard | Request Tester |
|---|---|
| ![Dashboard](assets/images/screenshot-1.png) | ![Request Tester](assets/images/screenshot-2.png) |
| **Endpoint Explorer** | **Authentication** |
| ![Endpoint Explorer](assets/images/screenshot-3.png) | ![Authentication](assets/images/screenshot-4.png) |
| **Activity Logs** | **Performance** |
| ![Activity Logs](assets/images/screenshot-5.png) | ![Performance](assets/images/screenshot-6.png) |
| **Security** | **API Docs** |
| ![Security](assets/images/screenshot-7.png) | ![API Docs](assets/images/screenshot-8.png) |
| **Settings** | |
| ![Settings](assets/images/screenshot-9.png) | |

## Requirements

| | Minimum |
|---|---|
| WordPress | 6.2 (tested up to 6.9) |
| PHP | 8.1 |
| Database | MySQL 5.7+ or MariaDB 10.3+ |

## Quick start

1. Download the latest release zip, or clone this repository into `wp-content/plugins/wp-rest-api-toolkit`.
2. In wp-admin go to **Plugins → Add New → Upload Plugin**, upload the zip and click **Activate**.
3. Open **REST API Toolkit** in the admin menu.
4. In **Request Tester**, click **Send** to make your first request. The Dashboard starts filling up straight away.

The database tables are created automatically on activation. More details, including multisite, Docker and Local by Flywheel, are in [docs/INSTALLATION.md](docs/INSTALLATION.md).

## Usage

### Test an endpoint

Pick a method, enter a URL (your site's REST URL is pre-filled) and press **Send** or <kbd>Ctrl</kbd>/<kbd>⌘</kbd> + <kbd>Enter</kbd>.

| Auth option | How it runs |
|---|---|
| **Current session** | In-process, as you. Like a logged-in browser request with a valid REST nonce. Your cookie never travels over the network. |
| **No auth** | In-process, as an anonymous visitor. Use it to check what is public. |
| **Application Password / API key / Bearer / Basic** | A real HTTP request, so you test exactly what your integration will see. |

### Create an API key

Go to **Authentication → New API key**, choose the user the key acts as, the scope, optional namespaces and an expiry date. Copy the key: it is shown **only once**.

```bash
# Standard header
curl -H "Authorization: Bearer wprat_XXXXXXXXXXXXXXXX_YYYY…" \
     https://example.com/wp-json/wprat/v1/whoami

# If your server strips the Authorization header
curl -H "X-WPRAT-Key: wprat_XXXXXXXXXXXXXXXX_YYYY…" \
     https://example.com/wp-json/wp/v2/posts
```

| Response | Meaning |
|---|---|
| `401 wprat_invalid_key` | Unknown, wrong, revoked or expired key |
| `403 wprat_scope` | A read-only key tried to write |
| `403 wprat_namespace` | The namespace isn't allowed for this key |
| `429 wprat_rate_limited` | Too many failed attempts from this client |

### Generate API documentation

Open **API Docs**, tick the namespaces you want (or none, for all of them) and click **Generate OpenAPI** or **Generate Markdown**. You can then copy or download the result.

### Default settings

| Setting | Default |
|---|---|
| Activity logging (metadata only) | **On** |
| Request inspection | **Off** (opt-in) |
| Body capture | **Off** (opt-in, redacted, 4 KB limit) |
| Performance and security monitoring | On |
| Log retention | 30 days |
| External API testing | **Disabled** (this site only) |
| Delete data on uninstall | Off |

## WP-CLI

```bash
wp rest-toolkit routes --namespace=wp/v2           # list routes
wp rest-toolkit stats --range=30d                  # request statistics
wp rest-toolkit logs list --status=errors --limit=50
wp rest-toolkit logs export --format=csv > logs.csv
wp rest-toolkit logs purge --older-than=14 --yes
wp rest-toolkit credentials create --name="CI" --user=admin --scope=read --expires=2027-06-30
wp rest-toolkit credentials list
wp rest-toolkit credentials revoke 3
wp rest-toolkit docs --format=openapi > openapi.json
wp rest-toolkit db --migrate                       # check / repair tables
wp rest-toolkit demo --days=7 --yes                # fill a test site with demo data
```

## REST endpoints

| Endpoint | Access | Returns |
|---|---|---|
| `GET /wp-json/wprat/v1/whoami` | Any authenticated user | User, auth method and credential details |
| `GET /wp-json/wprat/v1/stats?range=7d` | `wprat_manage` capability | Summary metrics for external monitoring |
| `GET /wp-json/wprat/v1/openapi` | `wprat_manage`, or public when enabled | OpenAPI 3.0 spec of the site |
| `POST /wp-json/wprat/v1/auth/token` | Public (when JWT is enabled) | Access + refresh token |
| `POST /wp-json/wprat/v1/auth/refresh` | Public (when JWT is enabled) | New token pair (old refresh token revoked) |
| `POST /wp-json/wprat/v1/auth/revoke` | Refresh token, or authenticated user | Revokes one or all sessions |
| `GET /wp-json/wprat/v1/auth/validate` | Valid JWT | Token details |
| `GET /wp-json/wprat-custom/v1/{slug}` | As configured | Your no-code endpoints |

The full API and the available hooks are documented in [docs/API.md](docs/API.md).

## Security & privacy

- **Access control:** every admin action uses a nonce plus a capability check (`wprat_manage`). There are no public (`nopriv`) AJAX handlers. Keys can only be issued for users you are allowed to edit.
- **API keys:** 238-bit random secrets, stored only as HMAC-SHA256 hashes and compared in constant time. They are shown once, and failed attempts are rate-limited per IP.
- **SSRF protection:** private, loopback, link-local, CGNAT, reserved and cloud-metadata ranges (IPv4 and IPv6) are blocked. DNS is pinned, every redirect is re-validated, credentials are dropped on cross-host redirects, TLS verification is always on, and timeouts and size limits apply.
- **Redaction:** Authorization headers, cookies, passwords, tokens, keys, nonces and personal fields are masked before anything is stored.
- **Privacy:** metadata-only logging by default, anonymised IPs and automatic retention. Nothing leaves your site unless you configure alerts or webhooks.
- **Opt-in protection:** access rules, rate limits, CORS, JWT and the cache are all off by default. Access rules can run in Preview mode first, and administrators are never blocked.
- **JWT:** HS256 tokens signed with a site secret mixed with `wp_salt()`, `iss`/`exp`/`nbf` and a per-user version (instant revoke); refresh tokens are stored as HMAC hashes and rotate on every use; logins are rate-limited.
- **Outgoing requests** (monitors, alerts, webhooks) use the same SSRF protection; webhook and alert destinations must be public HTTPS URLs.

More detail is in [docs/SECURITY.md](docs/SECURITY.md). To report a vulnerability, see [SECURITY.md](SECURITY.md).

## Development

```bash
git clone https://github.com/OWNER/wp-rest-api-toolkit.git
cd wp-rest-api-toolkit
composer install

# Optional local WordPress on http://localhost:8080 with the plugin mounted
cp .env.example .env        # set your own local passwords
docker compose up -d
```

### Tests & coding standards

```bash
# Use a THROWAWAY database — the WordPress test suite empties it.
export WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php

vendor/bin/phpunit                                  # single site
vendor/bin/phpunit -c phpunit-multisite.xml.dist    # multisite
vendor/bin/phpcs                                    # WordPress Coding Standards
php bin/make-pot.php                                # regenerate the translation template
```

The current suite has 107 tests (single site and multisite) and reports no WPCS violations. See [docs/TEST-REPORT.md](docs/TEST-REPORT.md).

### Project structure

```
wp-rest-api-toolkit/
├── wp-rest-api-toolkit.php   # bootstrap
├── uninstall.php             # opt-in data removal
├── includes/                 # core classes (namespace WPRAT\)
│   ├── Admin/                # menu, assets, notices, AJAX router
│   ├── Modules/              # one class per feature
│   ├── Helpers/              # redactor, validator, sanitizer
│   └── CLI/                  # WP-CLI commands
├── templates/                # admin screens and layout
├── assets/                   # CSS design system, JS (jQuery + SVG charts)
├── database/                 # schema.sql + migrations
├── languages/                # .pot translation template
├── tests/                    # PHPUnit tests
└── docs/                     # installation, architecture, database, security, API
```

How it fits together is explained in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) and [docs/DATABASE.md](docs/DATABASE.md).

## FAQ

<details>
<summary><strong>Does it slow down my site?</strong></summary>

Only REST API requests are monitored, never normal page views. Each request adds one small database row. On busy sites, lower the sample rate (errors are always logged) or exclude noisy routes in Settings.
</details>

<details>
<summary><strong>Does it store passwords or request bodies?</strong></summary>

No. By default only metadata is logged. Bodies are stored only when you enable both inspection and body capture, and even then secrets and personal fields are redacted.
</details>

<details>
<summary><strong>Will it block or disable endpoints?</strong></summary>

No. The security monitor only observes and recommends.
</details>

<details>
<summary><strong>API keys or Application Passwords: which should I use?</strong></summary>

Application Passwords (WordPress core) carry the user's full permissions. Toolkit API keys can be read-only, limited to specific namespaces and set to expire. Use whichever fits; the toolkit manages both.
</details>

<details>
<summary><strong>Why are Application Passwords unavailable?</strong></summary>

WordPress requires HTTPS, or a site marked as a local development environment. Security plugins can also disable them. The Authentication screen shows the exact reason.
</details>

<details>
<summary><strong>What happens on deactivate or uninstall?</strong></summary>

Deactivating keeps everything. Uninstalling deletes data only if **Delete all toolkit data when the plugin is uninstalled** is enabled in Settings.
</details>

## Roadmap

- [x] Request collections, environments, tests and runner (1.1)
- [x] Postman / OpenAPI import (1.1)
- [x] Scheduled email reports and Slack / webhook alerts (1.1)
- [ ] GraphQL (WPGraphQL) explorer
- [ ] Team sharing of collections

Ideas are welcome. [Open an issue](../../issues/new/choose).

## Contributing

Pull requests are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md) first, and see the [CHANGELOG](CHANGELOG.md) for release history.

## License

[GPL-2.0-or-later](LICENSE). Free to use, modify and share.
