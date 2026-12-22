# Problème du jour : public, jugé par le serveur ; la solution ne figure pas dans la position du jour.
new_session
puzzle_day=$(date -u +%F)
expect_api 200 /api/puzzles.php '{"action":"today"}' "\"day\":\"$puzzle_day\""
[[ "$body" == *'"legalMoves":['* && "$body" != *'"line"'* ]] || fail "POST /api/puzzles.php today : position absente ou solution divulguée"
expect_api 422 /api/puzzles.php "{\"action\":\"attempt\",\"day\":\"$puzzle_day\",\"moves\":[\"a1a1\"]}" 'Coup illégal.'
expect_api 422 /api/puzzles.php "{\"action\":\"attempt\",\"day\":\"$puzzle_day\",\"moves\":[]}" 'Coup illégal.'
expect_api 409 /api/puzzles.php '{"action":"attempt","day":"2000-01-01","moves":["e2e4"]}' 'Le problème a changé : recharge la page.'
expect_api 409 /api/puzzles.php '{"action":"solution","day":"2000-01-01"}' 'Le problème a changé : recharge la page.'
expect_api 200 /api/puzzles.php "{\"action\":\"solution\",\"day\":\"$puzzle_day\"}" '"line":['
