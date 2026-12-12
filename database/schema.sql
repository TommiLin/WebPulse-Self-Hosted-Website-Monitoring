CREATE TABLE schema_migrations (version INTEGER PRIMARY KEY, applied_at INTEGER NOT NULL);
CREATE TABLE users (
 id INTEGER PRIMARY KEY, username TEXT NOT NULL UNIQUE, email TEXT UNIQUE,
 password TEXT NOT NULL, email_verified_at INTEGER, session_version INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL
);
CREATE TABLE organizations (id INTEGER PRIMARY KEY, name TEXT NOT NULL, created_at INTEGER NOT NULL);
CREATE TABLE memberships (
 user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
 role TEXT NOT NULL CHECK(role IN ('owner','admin','operator','viewer')),
 PRIMARY KEY(user_id, organization_id)
);
CREATE TABLE monitors (
 id INTEGER PRIMARY KEY, organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
 name TEXT NOT NULL, target TEXT NOT NULL, interval_min INTEGER NOT NULL DEFAULT 5 CHECK(interval_min BETWEEN 1 AND 1440),
 status INTEGER CHECK(status IN (0,1)), paused INTEGER NOT NULL DEFAULT 0 CHECK(paused IN (0,1)),
 last_check INTEGER, next_check INTEGER NOT NULL, response_time INTEGER, status_code INTEGER, error TEXT,
 lease_token TEXT, lease_until INTEGER, ssl_days_left INTEGER, ssl_checked_at INTEGER,
 ssl_error TEXT, ssl_last_notified_at TEXT
);
CREATE INDEX idx_monitors_due ON monitors(paused,next_check);
CREATE TABLE checks (
 id INTEGER PRIMARY KEY, monitor_id INTEGER NOT NULL REFERENCES monitors(id) ON DELETE CASCADE,
 status_code INTEGER NOT NULL, response_time INTEGER NOT NULL, is_success INTEGER NOT NULL CHECK(is_success IN (0,1)),
 error TEXT, source TEXT NOT NULL CHECK(source IN ('scheduled','manual')), created_at INTEGER NOT NULL
);
CREATE INDEX idx_checks_monitor_time ON checks(monitor_id,created_at DESC,id DESC);
CREATE INDEX idx_checks_retention ON checks(created_at);
CREATE TABLE settings (
 organization_id INTEGER NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
 key TEXT NOT NULL, value TEXT NOT NULL, PRIMARY KEY(organization_id,key)
);
CREATE TABLE outbox (
 id INTEGER PRIMARY KEY, organization_id INTEGER REFERENCES organizations(id) ON DELETE CASCADE,
 monitor_id INTEGER REFERENCES monitors(id) ON DELETE SET NULL,
 channel TEXT NOT NULL CHECK(channel IN ('email','telegram')), recipient TEXT NOT NULL,
 subject TEXT NOT NULL, message TEXT NOT NULL, dedupe_key TEXT NOT NULL UNIQUE,
 state TEXT NOT NULL DEFAULT 'pending' CHECK(state IN ('pending','processing','sent','failed')),
 attempts INTEGER NOT NULL DEFAULT 0, available_at INTEGER NOT NULL, lease_token TEXT, lease_until INTEGER,
 last_error TEXT, created_at INTEGER NOT NULL, sent_at INTEGER
);
CREATE INDEX idx_outbox_due ON outbox(state,available_at);
CREATE TABLE notification_attempts (
 id INTEGER PRIMARY KEY, outbox_id INTEGER NOT NULL REFERENCES outbox(id) ON DELETE CASCADE,
 success INTEGER NOT NULL, error TEXT, created_at INTEGER NOT NULL
);
CREATE TABLE tokens (
 id INTEGER PRIMARY KEY, user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
 organization_id INTEGER REFERENCES organizations(id) ON DELETE CASCADE,
 purpose TEXT NOT NULL CHECK(purpose IN ('verify','reset','invite')),
 token_hash TEXT NOT NULL UNIQUE, email TEXT, role TEXT,
 expires_at INTEGER NOT NULL, used_at INTEGER, created_at INTEGER NOT NULL
);
CREATE TABLE rate_limits (key TEXT PRIMARY KEY, hits INTEGER NOT NULL, reset_at INTEGER NOT NULL);
CREATE TABLE audit_log (
 id INTEGER PRIMARY KEY, organization_id INTEGER REFERENCES organizations(id) ON DELETE CASCADE,
 user_id INTEGER REFERENCES users(id) ON DELETE SET NULL, action TEXT NOT NULL, created_at INTEGER NOT NULL
);
CREATE INDEX idx_audit_org_time ON audit_log(organization_id,created_at);
CREATE TABLE heartbeats (name TEXT PRIMARY KEY, checked_at INTEGER NOT NULL);
