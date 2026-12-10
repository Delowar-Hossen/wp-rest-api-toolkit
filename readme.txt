=== WP REST API Toolkit ===
Contributors: your-wordpress-org-username
Tags: rest api, jwt, cors, headless, api testing
Requires at least: 6.2
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Test, secure and monitor the WordPress REST API: Postman-style tester, JWT, CORS, access control, rate limits, uptime monitors and API docs.

== Description ==

**WP REST API Toolkit** adds a complete REST API workbench to your WordPress admin, so you can debug API problems without leaving WordPress.

It is built for WordPress developers, agencies, plugin authors and anyone connecting WordPress to an app, a headless front end, a mobile app or an automation tool.

= New in 1.1 =

* **API Health Score**: one A–F grade for your REST API with one-click fixes, plus a one-minute setup wizard.
* **Access Control**: hide the user list, require login for the API, or allow specific endpoints only to logged-in users, roles or API clients — with a Preview mode that blocks nothing until you are ready. Administrators are never blocked.
* **Rate limits** per IP, API key or user, with standard `429` and `Retry-After` responses.
* **JWT authentication** for mobile and headless apps (login, refresh with rotation, logout, session list).
* **Headless & CORS**: allow your front-end domains, expose hidden custom post types and taxonomies, add custom fields and ACF fields to responses, and a CORS checker that explains exactly what is wrong.
* **Collections, environments and tests** in the Request Tester, a collection runner, Postman and OpenAPI import/export, code snippets (cURL, JavaScript, Node, PHP, Python) and response compare.
* **Uptime monitors** for your endpoints and external APIs.
* **Alerts** by email, Slack or webhook, and a weekly API report.
* **Response cache** for public GET requests.
* **API change detector** that tells you when an update removes routes or parameters.
* **Interactive API docs** with "Try it" and an optional public OpenAPI URL.
* **Outgoing webhooks** (post published, user registered, WooCommerce order status…) signed with HMAC.
* **No-code endpoint builder** for clean read-only JSON endpoints.
* **AI Abilities** explorer for the WordPress 6.9 Abilities API and MCP.
* **Query details**: database queries and memory per request.

= Request Tester (Postman-style) =

* Send GET, POST, PUT, PATCH and DELETE requests.
* Add query parameters and headers, and send JSON, form, multipart or raw bodies.
* Test as yourself (logged in), as an anonymous visitor, or with an Application Password, a toolkit API key, a Bearer token or Basic auth.
* View the response pretty-printed with syntax highlighting, as raw text, or as headers. Copy or download it.
* Save requests, reuse them and see the last result of each one. Your recent requests are kept in history.
* Get a plain-language explanation of the response status, for example what a 401 or 403 actually means.

= Endpoint Explorer =

* Lists every registered REST route: core, your theme's and every plugin's.
* Shows methods, namespace, arguments, required parameters and authentication requirements.
* Search, filter by namespace or method, copy URLs and open any route in the tester with one click.
* Shows which routes have actually been used (seen in the logs) and which are only registered.
* Permission callbacks are described, never executed.

= Authentication Manager =

* **Toolkit API keys**: each key acts as a chosen user, with a read-only or read-and-write scope, optional namespace limits and an expiry date. You can revoke or regenerate a key, and see when it was last used.
* Keys are shown once and stored only as a secure hash. Failed attempts are rate-limited.
* **WordPress Application Passwords**: create, list and revoke yours through WordPress core.
* An authentication status check covers HTTPS, Application Password availability, Authorization header pass-through and cookie and nonce usage.

= Activity Logs =

* Every REST API request is logged with its method, endpoint, status, response time, size, user and error message.
* Search and filter by endpoint, method, status, source, user, date and slow requests.
* Delete single entries, selected entries or everything that matches a filter.
* Export to **CSV** or **JSON**.
* Automatic cleanup after 7, 15, 30, 60, 90 days or a custom number of days.

= Request Inspector (opt-in) =

* Records redacted request headers, query parameters, response headers and error details for live traffic.
* Capturing request and response bodies is a separate opt-in, with a size limit.

= Dashboard, Performance and Security =

* Dashboard: total, successful and failed requests, average response time, requests today and this week, top endpoints, recent errors and charts. Choose today, 7 days, 30 days or a custom range.
* Performance: average, median (p50), 95th percentile and maximum response times, slow requests, failing endpoints and a per-endpoint breakdown.
* Security: authentication failures, invalid keys, repeated failures from one client, route probing, error spikes, anonymous user listing and routes registered without a permission check, with recommendations.

= API Documentation Generator =

* Generates an **OpenAPI 3.0** specification you can import into Postman, Insomnia or Swagger UI.
* Or generates a readable **Markdown** API reference.
* Choose which namespaces to include.

= For developers =

* WP-CLI commands: `wp rest-toolkit routes`, `stats`, `logs`, `credentials`, `docs`, `db` and `demo`.
* Multisite support: each site has its own data, and network activation sets up every site.
* Extensible through filters and actions.

= Safe for production sites =

* Logs store metadata only. Request bodies are never stored unless you turn that on.
* Passwords, tokens, API keys, cookies, nonces and personal fields such as email and phone are redacted before anything is saved.
* IP addresses are anonymised.
* Testing external APIs is off by default. When you enable it, private, internal and cloud-metadata addresses are always blocked, redirects are re-checked and TLS certificates are always verified.
* The plugin never blocks requests or disables REST endpoints by itself. Access rules, rate limits, CORS and the cache are off until you turn them on, access rules can be tried in Preview mode first, and administrators are never blocked.
* Logging never changes API responses. A sample rate and route exclusions keep overhead low on busy sites.

== Installation ==

= From your WordPress dashboard =

1. Go to **Plugins → Add New → Upload Plugin**.
2. Upload `wp-rest-api-toolkit.zip` and click **Install Now**.
3. Click **Activate**.
4. Open **REST API Toolkit** in the admin menu.

= Manually =

1. Upload the `wp-rest-api-toolkit` folder to `/wp-content/plugins/`.
2. Activate the plugin on the **Plugins** screen.

The database tables are created automatically when you activate it. No setup is needed.

= Multisite =

Network-activate the plugin to set it up on every site. New sites are set up automatically.

== Frequently Asked Questions ==

= Who can use the toolkit? =

Administrators. Access is controlled by the `wprat_manage` capability, which you can give to other roles with any role editor plugin.

= Does it slow down my site? =

Only REST API requests are monitored, never normal page views. Each request adds one small database row. On very busy sites you can lower the sample rate in Settings (errors are always logged) or exclude noisy routes.

= Does it store request bodies or passwords? =

No. By default only metadata is logged. Bodies are stored only if you enable the Request Inspector and body capture, and even then passwords, tokens, keys and personal fields are redacted.

= Will it block or disable any REST endpoints? =

Not unless you ask it to. The security monitor only observes and gives recommendations. Access Control and rate limits are off by default; when you turn them on you can start in Preview mode, which only records what would have been blocked. Administrators are never blocked. Apart from that, the only requests it rejects are ones with an invalid API key or JWT.

= How do mobile or headless apps log in? =

Turn on JWT in Authentication. Apps send a username and (application) password to `/wp-json/wprat/v1/auth/token` and receive an access token and a refresh token. They send `Authorization: Bearer <access_token>` with each request and call `/auth/refresh` when it expires. You can see and revoke every app session.

= My React / Next.js app gets a CORS error. =

Open Headless & CORS, turn on the CORS manager and add your app's address (for example `https://app.example.com` or `http://localhost:3000`). Use the CORS checker on the same screen to see exactly what the browser would allow.

= Does it send data anywhere? =

Only if you set it up. Alerts go to the email addresses, Slack or webhook URL you enter, and outgoing webhooks go to the URLs you add. Nothing is sent to the plugin authors.

= How do I use a toolkit API key? =

Send it in a header:

`Authorization: Bearer wprat_xxxxxxxx…`

or, if your server strips the Authorization header:

`X-WPRAT-Key: wprat_xxxxxxxx…`

You can check it with `GET /wp-json/wprat/v1/whoami`.

= How is this different from Application Passwords? =

Application Passwords are built into WordPress and give the full permissions of a user. Toolkit API keys can be limited to read-only access and to specific namespaces, and they can expire. The toolkit manages both.

= Can I test external APIs? =

Yes, once an administrator enables it in **Settings → Request tester & external APIs**, either for a list of allowed hosts or for any public host. Private and internal addresses are always blocked.

= Application Passwords are unavailable. Why? =

WordPress only allows Application Passwords on HTTPS sites, or on sites marked as local development environments. A security plugin can also turn them off. The Authentication screen shows the exact reason.

= What happens when I deactivate or delete the plugin? =

Deactivating keeps all your data. Deleting the plugin removes its data only if you enabled **Delete all toolkit data when the plugin is uninstalled** in Settings.

= Does it work with WooCommerce and other plugins' APIs? =

Yes. Every registered REST namespace, for example `wc/v3`, shows up in the Endpoint Explorer, the logs and the docs generator.

== Screenshots ==

1. Dashboard with request activity, success rate, response times and top endpoints.
2. Request Tester: build a request and view the formatted response.
3. Endpoint Explorer: every route with its methods, arguments and permission details.
4. Authentication: toolkit API keys and Application Passwords.
5. Activity Logs with filters and CSV/JSON export.
6. Performance: p50/p95 response times, slow and failing endpoints.
7. Security monitor with exposure checks and recommendations.
8. API Docs: generate an OpenAPI 3.0 specification or a Markdown reference.
9. Settings: logging, privacy, retention and external API policy.
10. API Health Score with one-click fixes.
11. Access Control with Preview mode and rate limits.
12. Request Tester collections, environments, tests and the collection runner.
13. Headless & CORS with the CORS checker.
14. Uptime monitors.

== Changelog ==

= 1.1.0 - 2026-12-10 =
* New: API Health Score with one-click fixes and a setup wizard.
* New: Access Control with Preview mode, and rate limits per IP, key or user.
* New: JWT authentication with refresh-token rotation and session management.
* New: Headless & CORS manager, CORS checker, custom post types, taxonomies, custom fields and ACF in the REST API.
* New: Request Tester collections and folders, environments with variables, tests, collection runner, Postman/OpenAPI import and export, code snippets and response compare.
* New: Uptime monitors, alerts (email, Slack, webhook) and weekly report.
* New: Response cache, query details, API change detector, interactive docs and public OpenAPI URL.
* New: Outgoing webhooks, no-code endpoint builder and AI Abilities explorer.
* New: `wp rest-toolkit demo` and a WordPress Playground live preview.
* Improved: navigation grouped into Build & test, Secure, Monitor and Automate.

= 1.0.0 - 2026-12-10 =
* Initial release.
* Dashboard with real-data metrics and charts.
* Request Tester with saved requests and history.
* Endpoint Explorer.
* Authentication Manager (toolkit API keys and Application Passwords).
* Opt-in Request Inspector with redaction.
* Activity Logs with CSV/JSON export and automatic retention.
* Performance and Security monitoring.
* OpenAPI 3.0 and Markdown documentation generator.
* WP-CLI commands and multisite support.

== Upgrade Notice ==

= 1.1.0 =
Adds JWT, CORS, access control, rate limits, uptime monitors, alerts, collections and much more. All new protection features are off until you turn them on.

= 1.0.0 =
Initial release.

== Privacy ==

WP REST API Toolkit does not send any data to the plugin authors or to any service you have not set up yourself. If you configure alerts or outgoing webhooks, the toolkit sends alert text or the chosen event data (for example a post title and link) to the addresses you enter.

It stores the following in your own database:

* Activity logs: method, endpoint, status, response time, response size, WordPress user ID and error message for each REST request.
* Security events: an anonymised IP address (for example 203.0.113.0) and a one-way hash of the IP.
* Request inspection (only if you enable it): redacted headers and parameters, and bodies only if you also enable body capture.
* JWT sessions (only if you enable JWT): the user ID, the device name the app sends, and a one-way hash of each refresh token.
* Uptime checks and webhook deliveries: status code, time and error message — never response or payload bodies.

All records are deleted automatically after the retention period you choose (30 days by default).
