-- ============================================================
--  601 — Académie : les leçons et leurs étapes passent en base.
--  Elles étaient des fichiers (content/academy/) ; la base devient
--  leur seule copie, écrite par l'administration du site.
--  Les coups sont en UCI, séparés par une espace (vide si aucun) ;
--  une étape dont « accept » n'est pas vide est une question.
--  SQL commun à MySQL, SQLite et PostgreSQL : index à part,
--  pas de type propre à un moteur.
-- ============================================================
CREATE TABLE IF NOT EXISTS academy_lessons (
  id          VARCHAR(64)  NOT NULL,
  kind        VARCHAR(8)   NOT NULL,
  title       VARCHAR(120) NOT NULL,
  summary     VARCHAR(300) NOT NULL,
  fen         VARCHAR(100) NOT NULL,
  orientation VARCHAR(5)   NOT NULL DEFAULT 'white',
  status      VARCHAR(9)   NOT NULL DEFAULT 'draft',
  position    INT          NOT NULL DEFAULT 0,
  created_by  VARCHAR(32)  DEFAULT NULL,
  created_at  DATETIME(3)  NOT NULL,
  updated_at  DATETIME(3)  NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_academy_lessons_catalogue ON academy_lessons (status, kind, position);

CREATE TABLE IF NOT EXISTS academy_steps (
  lesson_id VARCHAR(64)       NOT NULL,
  idx       SMALLINT UNSIGNED NOT NULL,
  body      TEXT              NOT NULL,
  play      TEXT              NOT NULL,
  accept    TEXT              NOT NULL,
  hint      VARCHAR(300)      DEFAULT NULL,
  reply     TEXT              NOT NULL,
  PRIMARY KEY (lesson_id, idx),
  CONSTRAINT fk_academy_steps_lesson FOREIGN KEY (lesson_id) REFERENCES academy_lessons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
