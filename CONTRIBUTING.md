# Contributing to WP REST API Toolkit

Thanks for helping! This is how to get a change merged.

## Ground rules
- Be respectful. Assume good intent.
- Open an issue before large changes so we can agree on the approach.
- Security problems go through [SECURITY.md](SECURITY.md), **not** public issues.

## Setup
```bash
composer install
cp .env.example .env && docker compose up -d   # optional local WordPress
```

## Coding standards
- PHP 8.1+, namespaced classes under `WPRAT\`, one class per `class-*.php` file (see `includes/class-autoloader.php`).
- WordPress Coding Standards: `vendor/bin/phpcs` must report no violations.
- Every admin action goes through `WPRAT\Admin\Ajax::add()`, which enforces the nonce and capability check.
- All SQL uses `$wpdb->prepare()` with placeholders. Build dynamic `WHERE` clauses only from fixed fragments.
- Escape all output: `esc_html`, `esc_attr` and `esc_url` in PHP, and `WPRATApp.esc()` in JS.
- Never log or store secrets. Pass anything user-supplied through `Helpers\Redactor`.
- Make strings translatable with the `wp-rest-api-toolkit` text domain.

## Tests
```bash
WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php vendor/bin/phpunit
WP_PHPUNIT__TESTS_CONFIG=/path/to/wp-tests-config.php vendor/bin/phpunit -c phpunit-multisite.xml.dist
```
Add or update tests for every behaviour change. Use a throwaway database: the test suite empties it.

## Pull requests
1. Branch from `main`.
2. Keep each PR focused on one change and describe what you changed and why.
3. Make sure CI is green (lint, PHPUnit, PHPCS, Plugin Check).
4. Add an entry under "Unreleased" in `CHANGELOG.md`.
