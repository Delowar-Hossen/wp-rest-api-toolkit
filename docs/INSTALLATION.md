# Installation

## Standard install
1. Copy `wp-rest-api-toolkit/` into `wp-content/plugins/`, or upload a zip of it under **Plugins → Add New → Upload Plugin**.
2. Activate it. Activation:
   - creates the 5 tables with `dbDelta()` (utf8mb4, site prefix),
   - stores schema version `wprat_db_version`,
   - grants the `wprat_manage` capability to Administrators,
   - schedules the daily `wprat_daily_cleanup` cron event.
3. Go to **REST API Toolkit → Dashboard**.

If tables are ever missing, a notice appears on the toolkit screens. Deactivate and reactivate, or run `wp rest-toolkit db --migrate`.

## Multisite
- **Network activate**: tables are created for every existing site, and new sites are set up automatically (`wp_initialize_site`).
- **Per-site activation**: works as on a single site.
- Each site keeps its own data. Super admins can always access the toolkit.

## Granting access to other roles
The toolkit uses one capability, `wprat_manage`. Give it to another role with any role editor or in code:
```php
get_role( 'editor' )->add_cap( 'wprat_manage' );
```
Users with this capability can only create API keys for themselves or for users they can edit, which prevents privilege escalation.

## Local development (Docker)
```bash
cp .env.example .env      # set your own local passwords
docker compose up -d
# WordPress: http://localhost:8080 — finish the installer, then activate the plugin.
```
The plugin folder is mounted live into the container.

## Local by Flywheel / other local stacks
Put the folder in `app/public/wp-content/plugins/` and activate it. Local sites use `WP_ENVIRONMENT_TYPE=local`, so Application Passwords work without HTTPS.

## Uninstall
Deleting the plugin removes its cron event. Tables, options, capabilities and history are deleted **only** if **Settings → Delete all toolkit data when the plugin is uninstalled** is enabled.
