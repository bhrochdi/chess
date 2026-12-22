CREATE TABLE IF NOT EXISTS puzzle_solves (
  user_id TEXT NOT NULL REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  day TEXT NOT NULL CHECK (length(day) = 10),
  solved_at INTEGER NOT NULL,
  PRIMARY KEY (user_id, day)
);
