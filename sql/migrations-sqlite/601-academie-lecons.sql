-- ============================================================
--  601 — Académie : jumelle SQLite de sql/migrations/601-academie-lecons.sql
--  (les leçons et leurs étapes, coups en UCI séparés par une espace).
-- ============================================================
CREATE TABLE academy_lessons (
  id          TEXT    NOT NULL PRIMARY KEY CHECK (length(id) <= 64),
  kind        TEXT    NOT NULL CHECK (length(kind) <= 8),
  title       TEXT    NOT NULL CHECK (length(title) <= 120),
  summary     TEXT    NOT NULL CHECK (length(summary) <= 300),
  fen         TEXT    NOT NULL CHECK (length(fen) <= 100),
  orientation TEXT    NOT NULL DEFAULT 'white' CHECK (length(orientation) <= 5),
  status      TEXT    NOT NULL DEFAULT 'draft' CHECK (length(status) <= 9),
  position    INTEGER NOT NULL DEFAULT 0,
  created_by  TEXT    DEFAULT NULL CHECK (length(created_by) <= 32),
  created_at  TEXT    NOT NULL,
  updated_at  TEXT    NOT NULL
);

CREATE INDEX idx_academy_lessons_catalogue ON academy_lessons (status, kind, position);

CREATE TABLE academy_steps (
  lesson_id TEXT    NOT NULL REFERENCES academy_lessons (id) ON DELETE CASCADE CHECK (length(lesson_id) <= 64),
  idx       INTEGER NOT NULL,
  body      TEXT    NOT NULL,
  play      TEXT    NOT NULL,
  accept    TEXT    NOT NULL,
  hint      TEXT    DEFAULT NULL CHECK (length(hint) <= 300),
  reply     TEXT    NOT NULL,
  PRIMARY KEY (lesson_id, idx)
);
