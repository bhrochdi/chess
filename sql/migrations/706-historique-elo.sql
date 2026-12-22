-- ============================================================
--  706 — historique du classement Elo (courbe du profil).
--  Une ligne par compte et par partie en ligne comptée : classement
--  après la partie et variation. Les parties jouées avant cette
--  migration n'y figurent pas (leur classement d'alors est perdu).
--  Supprimée avec le compte.
-- ============================================================
CREATE TABLE IF NOT EXISTS rating_history (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id VARCHAR(32) NOT NULL,
  game_id VARCHAR(16) NOT NULL,
  rating INT NOT NULL,
  delta INT NOT NULL,
  created_at BIGINT NOT NULL,
  KEY idx_rating_history_user (user_id, id),
  CONSTRAINT fk_rating_history_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
