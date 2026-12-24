# Académie : catalogue ouvert à tous, leçons réservées aux comptes inscrits ; lues par le serveur, jamais servies telles quelles.
expect_status 404 GET /content/academy/catalogue.json
expect_status 404 GET /api/../content/academy/catalogue.json
new_session
expect_api 200 /api/academy.php '{"action":"catalogue"}' '"id":"mat-du-couloir"'
expect_api 403 /api/academy.php '{"action":"open","lessonId":"mat-du-couloir"}' 'Connexion requise.'
expect_api 200 /api/auth.php '{"action":"guest"}' '"provider":"guest"'
expect_api 200 /api/academy.php '{"action":"catalogue"}' '"status":"nouveau"'
expect_api 403 /api/academy.php '{"action":"summary"}' "Crée un compte pour suivre l'Académie."
new_session
register_user
expect_api 200 /api/academy.php '{"action":"catalogue"}' '"id":"mat-du-couloir"'
expect_api 200 /api/academy.php '{"action":"summary"}' '"total":31'
# La page annonce sa langue : mêmes leçons, textes traduits ; un code inconnu rend le français.
expect_api 200 /api/academy.php '{"action":"catalogue","lang":"en"}' '"slug":"back-rank-mate"'
expect_api 200 /api/academy.php '{"action":"open","lessonId":"mat-du-couloir","lang":"en"}' '"title":"The back-rank mate"'
expect_api 200 /api/academy.php '{"action":"open","lessonId":"mat-du-couloir","lang":"xx"}' '"title":"Le mat du couloir"'
expect_api 422 /api/academy.php '{"action":"open","lessonId":"mat-du-couloir","lang":1}' 'Paramètre « lang » manquant ou invalide.'
expect_api 200 /api/academy.php '{"action":"open","lessonId":"mat-du-couloir"}' '"index":0'
expect_api 422 /api/academy.php '{"action":"step","lessonId":"mat-du-couloir","index":4}' 'Étape non disponible.'
expect_api 404 /api/academy.php '{"action":"open","lessonId":"absente"}' 'Leçon introuvable.'
# Le cours se termine : trois explications, la question (Tb8#), la conclusion.
for i in 0 1 2; do
    expect_api 200 /api/academy.php "{\"action\":\"advance\",\"lessonId\":\"mat-du-couloir\",\"index\":$i}" "\"index\":$((i + 1))"
done
expect_api 200 /api/academy.php '{"action":"answer","lessonId":"mat-du-couloir","index":3,"uci":"b1b2"}' '"correct":false'
expect_api 200 /api/academy.php '{"action":"answer","lessonId":"mat-du-couloir","index":3,"uci":"b1b8"}' '"correct":true'
expect_api 200 /api/academy.php '{"action":"advance","lessonId":"mat-du-couloir","index":4}' '"finished":true'
expect_api 200 /api/academy.php '{"action":"summary"}' '"finished":1'
# Écriture des leçons : réservée aux administrateurs (le contrôle n'a pas de compte administrateur).
for action in adminList adminGet preview create update setStatus move delete; do
    expect_api 403 /api/academy.php "{\"action\":\"$action\",\"lessonId\":\"mat-du-couloir\",\"lesson\":{},\"status\":\"draft\",\"direction\":\"up\"}" 'Action réservée aux administrateurs.'
done
