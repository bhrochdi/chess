# Comptes : session anonyme, invité, inscription, mauvais mot de passe, présence, actions retirées.
# L'empreinte du mot de passe ($2y$…) ne figure dans aucune réponse.
no_hash() { [[ "$body" != *'$2y$'* ]] || fail "POST /api/auth.php $1 : empreinte de mot de passe dans la réponse"; }

new_session
expect_api 200 /api/auth.php '{"action":"me"}' '"user":null'
expect_api 200 /api/auth.php '{"action":"online"}' '"players":['
expect_api 200 /api/auth.php '{"action":"guest"}' '"provider":"guest"'
expect_api 409 /api/auth.php '{"action":"guest"}' 'Tu es déjà connecté.'
new_session
register_user
no_hash register
expect_api 200 /api/auth.php '{"action":"heartbeat"}' '"ok":true'
expect_api 200 /api/auth.php '{"action":"online"}' "\"pseudo\":\"$user_pseudo\""
# Administrateur ou non selon la base : seule l'absence d'empreinte est vérifiée.
api /api/auth.php '{"action":"list"}'
no_hash list
expect_api 200 /api/auth.php '{"action":"logout"}' '"ok":true'
expect_api 403 /api/auth.php "{\"action\":\"login\",\"identifiant\":\"$user_pseudo\",\"password\":\"mauvais-mot\"}" 'Identifiant ou mot de passe incorrect.'
expect_api 200 /api/auth.php "{\"action\":\"login\",\"identifiant\":\"$user_pseudo\",\"password\":\"motdepasse-smoke\"}" "\"pseudo\":\"$user_pseudo\""
no_hash login
expect_api 400 /api/auth.php '{"action":"ssoLogin","provider":"google","email":"a@b.fr","pseudo":"ab"}' 'Action inconnue.'
expect_api 400 /api/auth.php '{"action":"recordResult","gameId":"g1","outcome":"w"}' 'Action inconnue.'
new_session

# Purge des invités : réservée aux administrateurs.
new_session
expect_api 403 /api/auth.php '{"action":"purgeGuests"}' 'Connexion requise.'

# Confirmation de l'adresse e-mail : un lien inconnu est refusé sans session, le renvoi exige une connexion.
# Docker désactive la confirmation (MAIL_CONFIRMATION=off) : le compte est déjà confirmé et le renvoi répond 409 ;
# un serveur qui l'applique répond 200 (e-mail renvoyé).
new_session
expect_api 422 /api/auth.php '{"action":"confirmEmail","token":"000000000000000000000000000000000000000000000000"}' 'Lien de confirmation invalide ou expiré.'
expect_api 422 /api/auth.php '{"action":"confirmEmail","token":"pas-un-jeton"}' 'Lien de confirmation invalide ou expiré.'
expect_api 403 /api/auth.php '{"action":"resendConfirmation"}' 'Connexion requise.'
register_user
api /api/auth.php '{"action":"resendConfirmation"}'
[[ "$status" == 409 || "$status" == 200 ]] || fail "POST /api/auth.php resendConfirmation : $status au lieu de 409 ou 200 ($body)"
new_session

# Mot de passe oublié : la réponse ne dit pas si le compte existe. Sans service d'envoi (Docker), 409 pour tous.
api /api/auth.php "{\"action\":\"requestPasswordReset\",\"identifiant\":\"$user_pseudo\"}"
known_answer="$status $body"
[[ "$status" == 200 || "$status" == 409 ]] || fail "POST /api/auth.php requestPasswordReset : $status au lieu de 200 ou 409 ($body)"
api /api/auth.php '{"action":"requestPasswordReset","identifiant":"personne@example.org"}'
[[ "$status $body" == "$known_answer" ]] || fail "POST /api/auth.php requestPasswordReset : un compte inconnu se devine ($body)"
expect_api 422 /api/auth.php '{"action":"resetPassword","token":"000000000000000000000000000000000000000000000000","password":"nouveau-1"}' 'Ce lien ne marche plus'
expect_api 422 /api/auth.php '{"action":"resetPassword","token":"pas-un-jeton","password":"nouveau-1"}' 'Ce lien ne marche plus'

# Classement Elo, profil public et profil personnel.
new_session
register_user
api /api/auth.php '{"action":"me"}'
user_id=$(grep -o '"id":"u[0-9a-f]\{12\}"' <<<"$body" | head -n1 | cut -d'"' -f4)
expect_api 200 /api/auth.php '{"action":"leaderboard"}' "\"pseudo\":\"$user_pseudo\""
expect_api 200 /api/auth.php "{\"action\":\"profile\",\"id\":\"$user_id\"}" '"rating":1200'
expect_api 404 /api/auth.php '{"action":"profile","id":"u000000000000"}' 'Utilisateur introuvable.'
expect_api 200 /api/auth.php "{\"action\":\"ratingHistory\",\"id\":\"$user_id\"}" '"history":{"start":1200,"points":[]}'
expect_api 404 /api/auth.php '{"action":"ratingHistory","id":"u000000000000"}' 'Utilisateur introuvable.'
expect_api 200 /api/auth.php '{"action":"updateProfile","bio":"Joueuse du dimanche","avatarUrl":"https://example.org/a.png"}' '"bio":"Joueuse du dimanche"'
new_session
expect_api 403 /api/auth.php '{"action":"updateProfile","bio":"x"}' 'Connexion requise.'
new_session
