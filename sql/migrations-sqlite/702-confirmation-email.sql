ALTER TABLE users ADD COLUMN email_confirmed_at TEXT DEFAULT NULL;

UPDATE users SET email_confirmed_at = strftime('%Y-%m-%d %H:%M:%f', 'now') WHERE provider = 'local';

CREATE TABLE IF NOT EXISTS email_confirmations (
  token_hash TEXT NOT NULL PRIMARY KEY CHECK (length(token_hash) <= 64),
  user_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_email_confirmations_user ON email_confirmations (user_id);
CREATE INDEX IF NOT EXISTS idx_email_confirmations_expiry ON email_confirmations (expires_at);
