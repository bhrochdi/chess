-- ============================================================
--  705 — revanche d'une partie en ligne.
--  rematch_of : identifiant de la partie terminée dont celle-ci est la revanche.
--  invited_id : seul membre autorisé à prendre le siège libre de ce défi
--  (l'adversaire de la partie d'origine) ; NULL pour un défi ouvert à tous.
-- ============================================================
ALTER TABLE games ADD COLUMN rematch_of VARCHAR(16) DEFAULT NULL;
ALTER TABLE games ADD COLUMN invited_id VARCHAR(32) DEFAULT NULL;
CREATE INDEX idx_games_rematch ON games (rematch_of);
