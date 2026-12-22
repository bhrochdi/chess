# Échecs960 : position tirée par le serveur, roque noté « roi sur sa tour », variante inconnue et partie à deux refusées.
new_session
register_user
expect_api 200 /api/games.php '{"action":"create","mode":"ai","level":"ai-2","tc":null,"color":"w","variant":"chess960"}' '"variant":"chess960"'
expect_api 422 /api/games.php '{"action":"create","mode":"ai","level":"ai-2","tc":null,"variant":"atomic"}' 'Variante inconnue.'
expect_api 422 /api/games.php '{"action":"create","mode":"local","tc":null,"variant":"chess960"}' 'Les échecs960 se jouent contre l’ordinateur ou en ligne.'
expect_api 200 /api/games.php '{"action":"create","mode":"ai","level":"ai-2","tc":null,"color":"w"}' '"variant":"standard"'
