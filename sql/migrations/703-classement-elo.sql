-- ============================================================
--  703 — classement Elo des comptes (vague E).
--  rating : classement Elo, mis à jour après chaque partie en ligne
--  terminée entre deux comptes inscrits (ni invité, ni partie locale
--  ou contre l'ordinateur). 1200 par défaut, comme un nouveau joueur.
--  L'index sert le classement public (tri décroissant).
-- ============================================================
ALTER TABLE users ADD COLUMN rating INT NOT NULL DEFAULT 1200;
CREATE INDEX idx_users_rating ON users (rating);
