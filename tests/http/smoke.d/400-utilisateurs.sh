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

# Une relecture partie avec l'ancien cookie et traitée après la connexion ne pose aucun cookie : il remplacerait celui
# de la nouvelle session, et le joueur se retrouverait déconnecté.
expect_api 200 /api/auth.php '{"action":"guest"}' '"provider":"guest"'
old_jar=$(mktemp)
cp "$jar" "$old_jar"
register_user
for late_call in '{"action":"me"}' '{"action":"heartbeat"}'; do
    late_headers=$(curl -s -o /dev/null -D - -b "$old_jar" -H 'Content-Type: application/json' -H 'X-LC-Active: 1' --data-binary "$late_call" "$base/api/auth.php" | tr -d '\r')
    grep -qi '^HTTP/' <<<"$late_headers" || fail "POST /api/auth.php $late_call, ancien cookie : pas de réponse"
    grep -qi '^Set-Cookie:' <<<"$late_headers" && fail "POST /api/auth.php $late_call, ancien cookie : un cookie remplacerait la nouvelle session"
done
rm -f "$old_jar"
expect_api 200 /api/auth.php '{"action":"me"}' "\"pseudo\":\"$user_pseudo\""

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

# Connexion avec Google : sans identifiants (Docker), l'aller ramène à l'application, qui l'explique. Avec, il part
# chez Google. Un retour que ce navigateur n'a pas commencé est refusé.
google_location() { curl -s -o /dev/null -D - "$base/api/google.php$1" | tr -d '\r' | sed -n 's/^[Ll]ocation: //p'; }
api /api/auth.php '{"action":"me"}'
google_start=$(google_location '?debut=1')
if [[ "$body" == *'"google":true'* ]]; then
    [[ "$google_start" == https://accounts.google.com/*'scope=openid%20email'* ]] || fail "GET /api/google.php?debut=1 : renvoie vers « $google_start »"
else
    [[ "$body" == *'"google":false'* && "$google_start" == '/#/google/echec' ]] || fail "GET /api/google.php?debut=1 sans identifiants : « $google_start » ($body)"
fi
[[ "$(google_location '?code=x&state=y')" == '/#/google/echec' ]] || fail "GET /api/google.php?code=x&state=y : retour inconnu accepté"
expect_status 405 POST /api/google.php '{}'
expect_api 422 /api/auth.php '{"action":"googlePending","token":"000000000000000000000000000000000000000000000000"}' 'Cette connexion avec Google a expiré.'
expect_api 422 /api/auth.php '{"action":"googleSignUp","token":"pas-un-jeton","pseudo":"ana"}' 'Cette connexion avec Google a expiré.'
expect_api 422 /api/auth.php '{"action":"googleLink","token":"pas-un-jeton","password":"motdepasse-smoke"}' 'Cette connexion avec Google a expiré.'

# Mot de passe oublié : la réponse ne dit pas si le compte existe. Sans service d'envoi (Docker), 409 pour tous.
api /api/auth.php "{\"action\":\"requestPasswordReset\",\"identifiant\":\"$user_pseudo\"}"
known_answer="$status $body"
[[ "$status" == 200 || "$status" == 409 ]] || fail "POST /api/auth.php requestPasswordReset : $status au lieu de 200 ou 409 ($body)"
api /api/auth.php '{"action":"requestPasswordReset","identifiant":"personne@example.org"}'
[[ "$status $body" == "$known_answer" ]] || fail "POST /api/auth.php requestPasswordReset : un compte inconnu se devine ($body)"
# La langue de la page, donnée pour l'e-mail, ne change pas la réponse ; elle est un texte.
api /api/auth.php "{\"action\":\"requestPasswordReset\",\"identifiant\":\"$user_pseudo\",\"lang\":\"en\"}"
[[ "$status $body" == "$known_answer" ]] || fail "POST /api/auth.php requestPasswordReset en anglais : $status ($body)"
expect_api 422 /api/auth.php "{\"action\":\"requestPasswordReset\",\"identifiant\":\"$user_pseudo\",\"lang\":3}" 'Paramètre « lang » manquant ou invalide.'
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
