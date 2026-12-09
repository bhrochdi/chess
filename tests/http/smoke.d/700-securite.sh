# Les cookies d'audience sont facultatifs et ne donnent aucun droit d'administration.
new_session
expect_api 403 /api/security.php '{"action":"dashboard"}' 'Connexion requise.'
expect_api 403 /api/security.php '{"action":"logoutAll"}' 'Connexion requise.'
expect_api 200 /api/cookies.php '{"action":"status"}' '"allowed":null'
expect_api 403 /api/cookies.php '{"action":"visit","screen":"mobile"}' 'désactivée'
expect_api 200 /api/cookies.php '{"action":"choose","allowed":true}' '"allowed":true'
expect_api 200 /api/cookies.php '{"action":"visit","screen":"mobile"}' '"ok":true'
expect_api 200 /api/cookies.php '{"action":"choose","allowed":false}' '"allowed":false'
expect_api 403 /api/cookies.php '{"action":"visit","screen":"mobile"}' 'désactivée'
new_session
