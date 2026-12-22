-- ============================================================
--  707 — problème du jour : jours résolus par les comptes inscrits.
--  Une ligne par compte et par jour (UTC) ; la série s'en déduit.
--  Supprimée avec le compte.
-- ============================================================
CREATE TABLE IF NOT EXISTS puzzle_solves (
  user_id VARCHAR(32) NOT NULL,
  day CHAR(10) CHARACTER SET ascii NOT NULL,
  solved_at BIGINT NOT NULL,
  PRIMARY KEY (user_id, day),
  CONSTRAINT fk_puzzle_solves_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
