ALTER TABLE games ADD COLUMN start_fen TEXT DEFAULT NULL CHECK (length(start_fen) <= 100);
