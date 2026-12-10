-- WP REST API Toolkit — database schema (schema version 1.1.0)
--
-- Reference only: the plugin creates and upgrades these tables automatically on
-- activation with dbDelta() (see includes/class-database.php and class-migration.php).
-- Replace "wp_" with your table prefix if you import this manually.
-- All timestamps are stored in UTC.

-- Activity log: one row per logged REST request. Never contains bodies, headers or credentials.
CREATE TABLE IF NOT EXISTS wp_wprat_api_logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id char(36) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  route varchar(255) NOT NULL DEFAULT '',
  namespace varchar(100) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  response_size int(10) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(20) NOT NULL DEFAULT 'rest',          -- rest | tester | cli
  auth_method varchar(30) NOT NULL DEFAULT '',         -- none | cookie | application_password | toolkit_key | …
  error_code varchar(100) NOT NULL DEFAULT '',
  error_message varchar(255) NOT NULL DEFAULT '',      -- redacted
  is_slow tinyint(1) unsigned NOT NULL DEFAULT 0,
  db_queries smallint(5) unsigned NOT NULL DEFAULT 0,  -- 1.1.0: only when "Query details" is on
  memory_kb int(10) unsigned NOT NULL DEFAULT 0,       -- 1.1.0: peak memory added by the request
  cache_hit tinyint(1) unsigned NOT NULL DEFAULT 0,    -- 1.1.0: served from the response cache
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (id),
  KEY request_id (request_id),
  KEY created_at (created_at),
  KEY route_created (route(150), created_at),
  KEY status_created (status_code, created_at),
  KEY method (method),
  KEY user_id (user_id),
  KEY namespace (namespace)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- Toolkit API keys. Only HMAC-SHA256(secret, AUTH_SALT) is stored; the secret is shown once.
CREATE TABLE IF NOT EXISTS wp_wprat_credentials (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  key_id char(16) NOT NULL DEFAULT '',                 -- public identifier part of the key
  secret_hash char(64) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,      -- WordPress user the key acts as
  scope varchar(20) NOT NULL DEFAULT 'read',           -- read | read_write
  allowed_namespaces text NULL,                        -- newline separated; empty = all
  status varchar(20) NOT NULL DEFAULT 'active',        -- active | revoked | expired
  expires_at datetime NULL DEFAULT NULL,
  last_used_at datetime NULL DEFAULT NULL,
  use_count bigint(20) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  revoked_at datetime NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY key_id (key_id),
  KEY status (status),
  KEY user_id (user_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- Saved request-tester requests (per user). Passwords and tokens are never stored.
CREATE TABLE IF NOT EXISTS wp_wprat_saved_requests (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  collection varchar(190) NOT NULL DEFAULT '',          -- 1.1.0: folder / collection name
  sort_order int(11) NOT NULL DEFAULT 0,               -- 1.1.0
  method varchar(10) NOT NULL DEFAULT 'GET',
  url text NOT NULL,
  mode varchar(20) NOT NULL DEFAULT 'internal',
  headers longtext NULL,                               -- JSON, sensitive values redacted
  query_params longtext NULL,                          -- JSON
  body longtext NULL,                                  -- JSON {body, form, username}
  body_type varchar(30) NOT NULL DEFAULT 'none',
  auth_type varchar(30) NOT NULL DEFAULT 'session',
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  last_response longtext NULL,                         -- JSON, body truncated to 64 KB
  last_run_at datetime NULL DEFAULT NULL,
  tests longtext NULL,                                 -- 1.1.0: JSON list of assertions
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (id),
  KEY user_id (user_id),
  KEY collection (user_id, collection),
  KEY updated_at (updated_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- Opt-in request inspection records. Everything is redacted before insert.
CREATE TABLE IF NOT EXISTS wp_wprat_inspections (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  log_id bigint(20) unsigned NOT NULL DEFAULT 0,       -- logical link to wprat_api_logs.id (no FK, WP convention)
  request_id char(36) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  route varchar(255) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  response_size int(10) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source_ip varchar(45) NOT NULL DEFAULT '',           -- anonymised (wp_privacy_anonymize_ip)
  user_agent varchar(255) NOT NULL DEFAULT '',
  request_headers longtext NULL,
  query_params longtext NULL,
  request_body longtext NULL,                          -- only when body capture is enabled
  response_headers longtext NULL,
  response_meta longtext NULL,
  error_data longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (id),
  KEY log_id (log_id),
  KEY request_id (request_id),
  KEY created_at (created_at),
  KEY status_code (status_code)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- Security & audit events.
CREATE TABLE IF NOT EXISTS wp_wprat_security_events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_type varchar(50) NOT NULL DEFAULT '',
  severity varchar(10) NOT NULL DEFAULT 'info',        -- info | warning | critical
  route varchar(255) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  credential_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ip_hash char(64) NOT NULL DEFAULT '',                -- HMAC of the IP for correlation
  ip_display varchar(45) NOT NULL DEFAULT '',          -- anonymised IP
  message varchar(255) NOT NULL DEFAULT '',
  context longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY (id),
  KEY event_created (event_type, created_at),
  KEY created_at (created_at),
  KEY ip_hash (ip_hash),
  KEY severity (severity)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

-- JWT refresh tokens (1.1.0). Only an HMAC hash of each token is stored.
CREATE TABLE IF NOT EXISTS wp_wprat_jwt_tokens (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  token_hash char(64) NOT NULL DEFAULT '',
  device varchar(190) NOT NULL DEFAULT '',
  expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  last_used_at datetime NULL DEFAULT NULL,
  revoked_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY user_id (user_id),
  KEY expires_at (expires_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- Endpoint uptime monitors (1.1.0).
CREATE TABLE IF NOT EXISTS wp_wprat_monitors (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  method varchar(10) NOT NULL DEFAULT 'GET',
  url text NOT NULL,
  headers longtext NULL,
  interval_min smallint(5) unsigned NOT NULL DEFAULT 15,
  expected_status smallint(5) unsigned NOT NULL DEFAULT 200,
  max_ms int(10) unsigned NOT NULL DEFAULT 3000,
  contains_text varchar(255) NOT NULL DEFAULT '',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  state varchar(10) NOT NULL DEFAULT 'pending',
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  last_error varchar(255) NOT NULL DEFAULT '',
  last_checked_at datetime NULL DEFAULT NULL,
  next_check_at datetime NULL DEFAULT NULL,
  fail_count int(10) unsigned NOT NULL DEFAULT 0,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY next_check (enabled,next_check_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- Monitor check results (1.1.0). Pruned by the retention setting.
CREATE TABLE IF NOT EXISTS wp_wprat_monitor_checks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  monitor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ok tinyint(1) unsigned NOT NULL DEFAULT 0,
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  error varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY monitor_created (monitor_id,created_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- API change detector snapshots (1.1.0). Last 100 kept.
CREATE TABLE IF NOT EXISTS wp_wprat_route_snapshots (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  reason varchar(190) NOT NULL DEFAULT '',
  routes_hash char(32) NOT NULL DEFAULT '',
  route_count int(10) unsigned NOT NULL DEFAULT 0,
  routes longtext NULL,
  added longtext NULL,
  removed longtext NULL,
  changed longtext NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- Outgoing webhooks (1.1.0).
CREATE TABLE IF NOT EXISTS wp_wprat_webhooks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  event varchar(60) NOT NULL DEFAULT '',
  url text NOT NULL,
  secret varchar(64) NOT NULL DEFAULT '',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  last_status smallint(5) unsigned NOT NULL DEFAULT 0,
  last_sent_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY event (event,enabled)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- Webhook delivery log (1.1.0). No payload bodies are stored.
CREATE TABLE IF NOT EXISTS wp_wprat_webhook_deliveries (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  webhook_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event varchar(60) NOT NULL DEFAULT '',
  status_code smallint(5) unsigned NOT NULL DEFAULT 0,
  duration_ms decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
  error varchar(255) NOT NULL DEFAULT '',
  payload_size int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY webhook_created (webhook_id,created_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

-- No-code custom endpoints (1.1.0).
CREATE TABLE IF NOT EXISTS wp_wprat_custom_endpoints (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(100) NOT NULL DEFAULT '',
  title varchar(190) NOT NULL DEFAULT '',
  post_type varchar(40) NOT NULL DEFAULT 'post',
  fields longtext NULL,
  filters longtext NULL,
  per_page smallint(5) unsigned NOT NULL DEFAULT 10,
  access varchar(20) NOT NULL DEFAULT 'public',
  enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;
