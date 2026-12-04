-- ============================================================
--  600 — Académie : progression de chaque membre dans chaque
--  leçon. Les leçons elles-mêmes sont des fichiers
--  (content/academy/) ; lesson_id est le nom du fichier. La
--  ligne part avec le compte (clé étrangère).
-- ============================================================
CREATE TABLE IF NOT EXISTS academy_progress (
  user_id         VARCHAR(32)       NOT NULL,
  lesson_id       VARCHAR(64)       NOT NULL,
  step_reached    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  wrong_answers   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  solutions_shown SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  started_at      DATETIME(3)       NOT NULL,
  updated_at      DATETIME(3)       NOT NULL,
  finished_at     DATETIME(3)       DEFAULT NULL,
  PRIMARY KEY (user_id, lesson_id),
  CONSTRAINT fk_academy_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
