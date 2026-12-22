-- ============================================================
--  708 — analyse de partie : une ligne par partie analysée.
--  data : JSON produit par GameAnalysisService (note et annotation de chaque coup, bilan par camp).
--  Supprimée avec la partie.
-- ============================================================
CREATE TABLE IF NOT EXISTS game_analysis (
  game_id VARCHAR(16) NOT NULL,
  data MEDIUMTEXT NOT NULL,
  created_at BIGINT NOT NULL,
  PRIMARY KEY (game_id),
  CONSTRAINT fk_game_analysis_game FOREIGN KEY (game_id) REFERENCES games (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
