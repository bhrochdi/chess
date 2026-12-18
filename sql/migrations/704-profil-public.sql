-- ============================================================
--  704 — profil public enrichi (vague E).
--  bio : courte présentation libre, facultative.
--  avatar_url : image d'avatar hébergée ailleurs (aucun envoi de fichier
--  côté serveur) ; NULL affiche les initiales du pseudo, comme avant.
-- ============================================================
ALTER TABLE users ADD COLUMN bio VARCHAR(160) DEFAULT NULL;
ALTER TABLE users ADD COLUMN avatar_url VARCHAR(255) DEFAULT NULL;
