CREATE TABLE IF NOT EXISTS security_blocks (
  attempt_key TEXT NOT NULL PRIMARY KEY,
  expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_security_expiry ON security_blocks (expires_at);
CREATE TABLE IF NOT EXISTS audience_daily (
  visit_day TEXT NOT NULL,
  screen TEXT NOT NULL,
  visits INTEGER NOT NULL,
  PRIMARY KEY (visit_day, screen)
);
