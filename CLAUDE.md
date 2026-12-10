# CLAUDE.md — working notes for AI assistants on this repo

## What this is
WP REST API Toolkit, a WordPress plugin (PHP 8.1+, WP 6.2+). Namespace `WPRAT\`, prefix `wprat_`, text domain `wp-rest-api-toolkit`.

## Owner context
The owner is not a programmer. Do the work end to end (code, tests, docs). Don't hand them code to write. Ask before destructive actions, and before publishing or pushing.

## Layout
- `includes/` holds classes; the autoloader maps `WPRAT\Modules\Foo_Bar` to `includes/Modules/class-foo-bar.php`.
- `includes/Modules/` has one class per feature: a service layer (static methods used by AJAX, WP-CLI and tests) plus `ajax_*` handlers.
- `templates/admin/` holds screens, and `assets/js/` has one script per screen plus `admin.js` (UI library) and `charts.js`.
- Schema: `includes/class-database.php` and the reference copy `database/schema.sql`. Migrations live in `database/migrations/X-Y-Z.php`.

## Rules that must not be broken
- Register admin AJAX only through `Admin\Ajax::add()`.
- Use `$wpdb->prepare()` for all SQL, and escape all output (PHP `esc_*`, JS `WPRATApp.esc`).
- Never store or log secrets: use `Helpers\Redactor`. API keys are stored as an HMAC only.
- The tester must go through `Security::validate_outbound_url()`. Never disable `sslverify`.
- Logging must never change REST responses or block requests.
- Deactivation keeps data. Uninstall deletes data only when the site opted in.

## Commands
```bash
vendor/bin/phpunit                                # needs WP_PHPUNIT__TESTS_CONFIG (throwaway DB)
vendor/bin/phpunit -c phpunit-multisite.xml.dist
vendor/bin/phpcs                                  # must stay at zero violations
php bin/make-pot.php                              # regenerate languages/*.pot
```
