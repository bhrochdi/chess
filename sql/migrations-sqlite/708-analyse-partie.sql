CREATE TABLE IF NOT EXISTS game_analysis (
  game_id TEXT NOT NULL PRIMARY KEY REFERENCES games (id) ON DELETE CASCADE CHECK (length(game_id) <= 16),
  data TEXT NOT NULL,
  created_at INTEGER NOT NULL
);
