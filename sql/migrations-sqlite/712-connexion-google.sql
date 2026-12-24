CREATE TABLE IF NOT EXISTS google_accounts (
  google_id TEXT NOT NULL PRIMARY KEY CHECK (length(google_id) <= 255),
  user_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  linked_at INTEGER NOT NULL
);
CREATE UNIQUE INDEX IF NOT EXISTS uniq_google_accounts_user ON google_accounts (user_id);
CREATE TABLE IF NOT EXISTS google_holds (
  token_hash TEXT NOT NULL PRIMARY KEY CHECK (length(token_hash) <= 64),
  google_id TEXT NOT NULL CHECK (length(google_id) <= 255),
  email TEXT NOT NULL CHECK (length(email) <= 120),
  expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_google_holds_expiry ON google_holds (expires_at);
