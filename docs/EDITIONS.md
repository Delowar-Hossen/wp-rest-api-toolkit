# Free and Pro split (planned)

**In version 1.1 every feature is fully working and unlocked.** No licensing code is included.

This table records which features the feature report planned as Pro, so they can be locked later if a Pro edition is created (Freemius or a separate add-on, still to be decided). The report also said Pro features should appear in the free version as visible but locked options with a one-line explanation, and never as nagging banners.

| Area | Free | Planned Pro | Where it lives in the code |
|---|---|---|---|
| Everything from 1.0 | All of it | — | — |
| Health Score + setup wizard | Full | Scheduled scans with an emailed report (not built) | `Modules/class-health.php`, `class-onboarding.php` |
| Access Control | Presets (hide users, require login), per-route rules for everyone / logged-in / admins, Preview mode | Per-role rules and API-client-only rules | `Modules/class-access-control.php` (`LEVELS`: `roles`, `api_clients`) |
| Rate limits | — | All rate-limit rules | `Access_Control::rate_limit()`, `save_rate_rules()` |
| JWT | Issue, refresh, revoke, validate | Session (device) list | `Modules/class-jwt.php` |
| Headless & CORS | CORS, CORS checker, post types, taxonomies, meta and ACF fields | Export/import of the setup between sites (not built) | `Modules/class-headless.php` |
| Code snippets | All languages | — | `assets/js/request-tester.js` |
| Collections | Folders and environment variables | Tests, collection runner, Postman/OpenAPI import | `Modules/class-collections.php`, tester JS |
| Alerts | Weekly email summary | Slack, webhook URL and alert rules | `Modules/class-alerts.php` |
| Uptime monitors | — | All | `Modules/class-monitors.php` |
| Response cache | Basic GET caching | Per-route cache rules | `Modules/class-cache.php` (`rules`) |
| AI Abilities | Explorer and tester | — | `Modules/class-abilities.php` |
| Tier 3 (change detector, interactive docs, webhooks, endpoint builder, compare, query details) | Not decided in the report | Not decided | — |

## If a Pro edition is created

1. Add one helper, for example `WPRAT\Edition::is_pro()`, that returns true when a valid licence or the add-on plugin is active.
2. Check it in the server-side save and run handlers listed above (UI-only locking is not enough).
3. Show the locked options greyed out with one line of explanation and a link.
4. Keep existing user data if a licence expires: stop running Pro rules, never delete them.
