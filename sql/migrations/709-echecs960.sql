-- ============================================================
--  709 — échecs960 : position de départ propre à la partie.
--  start_fen : FEN de la position initiale d'une partie d'échecs960 ;
--  NULL aux échecs classiques (position habituelle).
-- ============================================================
ALTER TABLE games ADD COLUMN start_fen VARCHAR(100) DEFAULT NULL;
