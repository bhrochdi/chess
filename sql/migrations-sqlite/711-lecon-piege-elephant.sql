-- ============================================================
--  711 — leçon « Le piège de l'éléphant » : décompte de la dernière étape.
--  Il oubliait le cavalier pris en d5 et le fou rendu en d2.
--  REPLACE ne touche que cette phrase : un texte réécrit depuis par
--  l'administration reste tel quel.
--  Même instruction que la version MySQL.
-- ============================================================
UPDATE academy_steps
SET body = REPLACE(body,
  'les Noirs ont donné une dame et un pion, ils ont pris une dame et un fou. Ils ont une pièce de plus.',
  'les Noirs ont donné une dame, un fou et deux pions ; ils ont pris une dame, un fou, un cavalier et un pion. Ils ont gagné un cavalier contre un pion.')
WHERE lesson_id = 'piege-de-l-elephant' AND idx = 6;
