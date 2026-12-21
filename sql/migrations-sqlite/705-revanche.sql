ALTER TABLE games ADD COLUMN rematch_of TEXT DEFAULT NULL CHECK (length(rematch_of) <= 16);
ALTER TABLE games ADD COLUMN invited_id TEXT DEFAULT NULL CHECK (length(invited_id) <= 32);
CREATE INDEX idx_games_rematch ON games (rematch_of);
