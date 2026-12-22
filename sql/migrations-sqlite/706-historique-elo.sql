CREATE TABLE IF NOT EXISTS rating_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  game_id TEXT NOT NULL CHECK (length(game_id) <= 16),
  rating INTEGER NOT NULL,
  delta INTEGER NOT NULL,
  created_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rating_history_user ON rating_history (user_id, id);
