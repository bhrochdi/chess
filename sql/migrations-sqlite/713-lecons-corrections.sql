-- ============================================================
--  713 — leçons de l'Académie : phrases que l'échiquier dément.
--  La chasse au roi part de g8 ; Marshall offre sa dame à trois
--  pièces, sur une seule case ; Fischer mate avec une tour ; dans la
--  Toujours jeune la dame est en a4 ; dans le piège sibérien Dh2
--  n'est mat qu'une fois le cavalier f3 pris ; f7 ne touche pas h8.
--  REPLACE ne touche que ces phrases : un texte réécrit depuis par
--  l'administration reste tel quel.
--  Mêmes instructions que la version MySQL.
-- ============================================================
UPDATE academy_lessons
SET summary = REPLACE(summary, 'le roi noir de h8 jusqu''en g1', 'le roi noir de g8 jusqu''en g1')
WHERE id = 'la-chasse-au-roi';

UPDATE academy_lessons
SET summary = REPLACE(summary, 'offre sa dame sur trois cases à la fois', 'offre sa dame à trois pièces à la fois')
WHERE id = 'levitsky-marshall';

UPDATE academy_lessons
SET summary = REPLACE(summary, 'et mate avec ses pièces mineures', 'et mate avec une tour, deux fous et un cavalier')
WHERE id = 'la-partie-du-siecle';

UPDATE academy_steps
SET body = REPLACE(body,
  'dame en b3, tour en e1',
  'dame en a4, tour en e1')
WHERE lesson_id = 'la-toujours-jeune' AND idx = 1;

UPDATE academy_steps
SET body = REPLACE(body,
  'jusqu''au coin opposé',
  'le long de la première rangée, de g1 à c1')
WHERE lesson_id = 'la-partie-du-siecle' AND idx = 7;

UPDATE academy_steps
SET body = REPLACE(body,
  'Si la dame blanche avait fui en d1 ou en d3, c''était aussi Dh2#.',
  'Si la dame blanche avait fui en d1 ou en d3, 10...Cxf3+ aurait d''abord éliminé le défenseur de h2, et Dh2# suivait.')
WHERE lesson_id = 'piege-siberien' AND idx = 5;

UPDATE academy_steps
SET hint = REPLACE(hint,
  'Le cavalier g5 attaque deux cases voisines du roi.',
  'Cherche la case d''où le cavalier attaque h8.')
WHERE lesson_id = 'le-mat-a-l-etouffee' AND idx = 1;
