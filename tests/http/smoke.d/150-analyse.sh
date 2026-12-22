# Analyse de partie : lecture sans calcul, calcul réservé aux comptes et aux parties terminées, résultat gardé.
new_session
register_user
expect_api 200 /api/games.php '{"action":"create","mode":"ai","level":"ai-2","tc":null}' '"status":"playing"'
analysis_game=$(grep -o '"id":"g[0-9a-f]\{12\}"' <<<"$body" | head -n1 | cut -d'"' -f4)
expect_api 200 /api/games.php "{\"action\":\"move\",\"id\":\"$analysis_game\",\"uci\":\"e2e4\",\"ply\":0}" '"moves":["e4","'
expect_api 200 /api/analysis.php "{\"action\":\"get\",\"id\":\"$analysis_game\"}" '"analysis":null'
expect_api 409 /api/analysis.php "{\"action\":\"run\",\"id\":\"$analysis_game\"}" 'L’analyse est possible une fois la partie terminée.'
expect_api 200 /api/games.php "{\"action\":\"resign\",\"id\":\"$analysis_game\"}" '"status":"finished"'
expect_api 200 /api/analysis.php "{\"action\":\"run\",\"id\":\"$analysis_game\"}" '"depth":3'
expect_api 200 /api/analysis.php "{\"action\":\"get\",\"id\":\"$analysis_game\"}" '"plies":[{"uci":"e2e4","san":"e4"'
expect_api 404 /api/analysis.php '{"action":"get","id":"g000000000000"}' 'Partie introuvable.'
# Une partie contre l'ordinateur n'existe que pour son propriétaire ; sans compte, on ne lance pas de calcul.
new_session
expect_api 404 /api/analysis.php "{\"action\":\"get\",\"id\":\"$analysis_game\"}" 'Partie introuvable.'
expect_api 403 /api/analysis.php "{\"action\":\"run\",\"id\":\"$analysis_game\"}" 'Connexion requise.'
