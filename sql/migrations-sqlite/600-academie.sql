-- ============================================================
--  600 — Académie : jumelle SQLite de sql/migrations/600-academie.sql
--  (progression de chaque membre dans chaque leçon).
-- ============================================================
CREATE TABLE academy_progress (
  user_id         TEXT    NOT NULL REFERENCES users (id) ON DELETE CASCADE CHECK (length(user_id) <= 32),
  lesson_id       TEXT    NOT NULL CHECK (length(lesson_id) <= 64),
  step_reached    INTEGER NOT NULL DEFAULT 0,
  wrong_answers   INTEGER NOT NULL DEFAULT 0,
  solutions_shown INTEGER NOT NULL DEFAULT 0,
  started_at      TEXT    NOT NULL,
  updated_at      TEXT    NOT NULL,
  finished_at     TEXT    DEFAULT NULL,
  PRIMARY KEY (user_id, lesson_id)
);
