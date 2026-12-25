# Pages publiques et plan du site : lisibles sans compte ni JavaScript, avec leurs balises de référencement.
sitemap=$(curl -s -D - "$base/sitemap.xml" | tr -d '\r')
grep -qi '^HTTP/[0-9.]* 200' <<<"$sitemap" || fail "GET /sitemap.xml : statut inattendu"
grep -qi '^Content-Type: application/xml' <<<"$sitemap" || fail "GET /sitemap.xml : Content-Type inattendu"
for path in / /probleme /blog /blog/regles-des-echecs /tournoi /lecon /aide /lecon/mat-du-couloir /confidentialite /conditions; do
    grep -q "<loc>[^<]*$path</loc>" <<<"$sitemap" || fail "GET /sitemap.xml : $path absent"
done

for path in /probleme /blog /blog/regles-des-echecs /tournoi /lecon /aide /lecon/mat-du-couloir /confidentialite /conditions; do
    page=$(curl -s -D - "$base$path" | tr -d '\r')
    grep -qi '^HTTP/[0-9.]* 200' <<<"$page" || { fail "GET $path : statut inattendu"; continue; }
    grep -q '<title>[^<]\+ — Le Cercle</title>' <<<"$page" || fail "GET $path : titre absent"
    grep -q '<meta name="description" content="[^"]\+">' <<<"$page" || fail "GET $path : description absente"
    grep -q "<link rel=\"canonical\" href=\"[^\"]*$path\">" <<<"$page" || fail "GET $path : canonical absent"
    grep -q '<meta property="og:title"' <<<"$page" || fail "GET $path : Open Graph absent"
    grep -qi '^Set-Cookie:' <<<"$page" && fail "GET $path : cookie posé par une page publique"
done

# Une leçon se lit en entier : ses étapes, un échiquier par position, ses réponses repliées, ses voisines et les articles
# qui la citent. Un article a ses diagrammes.
lesson_page=$(curl -s "$base/lecon/le-coup-du-berger")
steps=$(grep -o '<section class="step">' <<<"$lesson_page" | wc -l)
((steps > 1)) || fail "GET /lecon/le-coup-du-berger : $steps étape au lieu de la leçon entière"
boards=$(grep -o '<svg class="board"' <<<"$lesson_page" | wc -l)
((boards > 1 && boards <= steps)) || fail "GET /lecon/le-coup-du-berger : $boards échiquiers pour $steps étapes"
grep -q '<details><summary>Voir la réponse</summary><p class="moves">' <<<"$lesson_page" || fail "GET /lecon/le-coup-du-berger : réponse repliée absente"
grep -q 'href="/#/lecon/le-coup-du-berger/compte"' <<<"$lesson_page" || fail "GET /lecon/le-coup-du-berger : lien pour jouer la leçon absent"
grep -q '<a rel="prev" href="/lecon/' <<<"$lesson_page" || fail "GET /lecon/le-coup-du-berger : leçon précédente absente"
grep -q '<a rel="next" href="/lecon/' <<<"$lesson_page" || fail "GET /lecon/le-coup-du-berger : leçon suivante absente"
grep -q 'href="/blog/mat-du-berger-et-comment-se-defendre"' <<<"$lesson_page" || fail "GET /lecon/le-coup-du-berger : article qui la cite absent"
article_page=$(curl -s "$base/blog/mat-du-berger-et-comment-se-defendre")
grep -q 'class="diagram"' <<<"$article_page" || fail "GET /blog/mat-du-berger-et-comment-se-defendre : diagramme absent"
grep -q 'data-fen' <<<"$article_page" && fail "GET /blog/mat-du-berger-et-comment-se-defendre : diagramme non dessiné"
for article in "/blog/mat-en-2-coups-exercices 10" "/en/blog/mate-in-2-chess-puzzles 10" "/blog/pieges-d-ouverture-aux-echecs 10" "/en/blog/chess-opening-traps 10" \
    "/blog/tactique-fourchette-clouage-enfilade 4" "/en/blog/chess-tactics-fork-pin-skewer 4"; do
    read -r path boards <<<"$article"
    expect_status 200 GET "$path"
    [[ $(curl -s "$base$path" | grep -o '<svg class="board"' | wc -l) -eq $boards ]] || fail "GET $path : $boards échiquiers attendus"
done

# Le problème du jour : son énoncé, la veille résolue, et rien de la solution du jour. La page et le plan du site changent à minuit UTC.
puzzle_day=$(date -u +%F)
for path in /probleme /en/puzzle; do
    puzzle_page=$(curl -s -D - "$base$path" | tr -d '\r')
    grep -q "<time datetime=\"$puzzle_day\">" <<<"$puzzle_page" || fail "GET $path : date du jour absente"
    grep -qE '<p class="moves">1(\.|…) ' <<<"$puzzle_page" || fail "GET $path : solution de la veille absente"
    grep -qE 'href="(/blog/mat-en-2-coups-exercices|/en/blog/mate-in-2-chess-puzzles)"' <<<"$puzzle_page" || fail "GET $path : article des dix mats absent"
    [[ $(grep -o '<svg class="board"' <<<"$puzzle_page" | wc -l) -eq 3 ]] || fail "GET $path : trois échiquiers attendus (le jour, la veille, le mat)"
    max_age=$(grep -i '^Cache-Control:' <<<"$puzzle_page" | grep -o '[0-9]\+')
    ((max_age >= 1 && max_age <= 300)) || fail "GET $path : cache de « $max_age » s au lieu de 300 au plus"
    # Le coup clé et le mat du jour, en notation anglaise et française, cherchés partout hors de la solution de la veille.
    rest=$(sed -e 's#<p class="moves">[^<]*##' -e 's#<figcaption>[^<]*##g' <<<"$puzzle_page")
    api /api/puzzles.php "{\"action\":\"solution\",\"day\":\"$puzzle_day\"}"
    for san in $(grep -o '"[^":]*[a-h][1-8][^":]*"' <<<"$body" | tr -d '"' | grep -E '^[KQRBN]|[+#=x]'); do
        for secret in "$san" "$(tr KQRBN RDTFC <<<"$san")"; do
            ! grep -qF -- "$secret" <<<"$rest" || fail "GET $path : le coup $secret de la solution du jour est dans la page"
        done
    done
done
grep -q "/probleme</loc><lastmod>$puzzle_day</lastmod>" <<<"$sitemap" || fail "GET /sitemap.xml : date du problème du jour absente"

help_page=$(curl -s "$base/aide")
grep -q '"@type":"FAQPage"' <<<"$help_page" || fail "GET /aide : données FAQPage absentes"

# Les mêmes pages en anglais, sous /en : leur langue, leur jumelle française, l'application ouverte en anglais.
for path in /en /en/puzzle /en/blog /en/blog/chess-rules-for-beginners /en/tournament /en/lesson /en/lesson/back-rank-mate /en/help /en/privacy /en/terms; do
    grep -q "<loc>[^<]*$path</loc>" <<<"$sitemap" || fail "GET /sitemap.xml : $path absent"
    page=$(curl -s -D - "$base$path" | tr -d '\r')
    grep -qi '^HTTP/[0-9.]* 200' <<<"$page" || { fail "GET $path : statut inattendu"; continue; }
    grep -q '<html lang="en"' <<<"$page" || fail "GET $path : page non déclarée en anglais"
    grep -q "<link rel=\"canonical\" href=\"[^\"]*$path\">" <<<"$page" || fail "GET $path : canonical absent"
    grep -q "<link rel=\"alternate\" hreflang=\"x-default\" href=\"[^\"]*$path\">" <<<"$page" || fail "GET $path : hreflang absent"
    grep -q 'hreflang="fr">Français</a>' <<<"$page" || fail "GET $path : lien vers le français absent"
    grep -q 'href="/?lang=en#/' <<<"$page" || fail "GET $path : lien vers l'application en anglais absent"
    grep -qi '^Set-Cookie:' <<<"$page" && fail "GET $path : cookie posé par une page publique"
done
# Une leçon a son nom dans chaque langue ; l'application l'ouvre par son identifiant.
english_lesson=$(curl -s "$base/en/lesson/back-rank-mate")
grep -q '<h1>The back-rank mate</h1>' <<<"$english_lesson" || fail "GET /en/lesson/back-rank-mate : leçon non traduite"
grep -q '<link rel="alternate" hreflang="fr" href="[^"]*/lecon/mat-du-couloir">' <<<"$english_lesson" || fail "GET /en/lesson/back-rank-mate : jumelle française absente"
grep -q 'href="/?lang=en#/lecon/mat-du-couloir/compte"' <<<"$english_lesson" || fail "GET /en/lesson/back-rank-mate : suite de la leçon absente"
french_lesson=$(curl -s "$base/lecon/mat-du-couloir")
grep -q 'hreflang="en" href="[^"]*/en/lesson/back-rank-mate"' <<<"$french_lesson" || fail "GET /lecon/mat-du-couloir : jumelle anglaise absente"
# La FAQ anglaise vient du catalogue de l'application : une traduction introuvable laisserait du français.
english_help=$(curl -s "$base/en/help")
grep -q '"@type":"FAQPage"' <<<"$english_help" || fail "GET /en/help : données FAQPage absentes"
grep -q 'Do I need an account to play' <<<"$english_help" || fail "GET /en/help : questions non traduites"
for path in /en/confidentialite /confidentialite/absent /en/tournoi /en/lecon /en/lesson/absent /en/lesson/mat-du-couloir /lecon/back-rank-mate /en/blog/absent /en/tournament/t000000000000 /en/blog/regles-des-echecs /encore; do
    expect_status 404 GET "$path"
done

# Thème : clair par défaut, le choix de l'application est repris par un script externe (la CSP interdit l'en ligne).
grep -q '<script src="/js/theme.js"></script>' <<<"$help_page" || fail "GET /aide : theme.js absent"
expect_status 200 GET /js/theme.js
expect_status 200 GET /css/pages.css

# Une seule adresse par page : la barre finale et /index.html y renvoient, paramètres compris.
expect_redirect() {
    local got
    got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$base$1")
    [[ "$got" == "301 $base$2" ]] || fail "GET $1 : « $got » au lieu de « 301 $base$2 »"
}
expect_redirect /index.html /
expect_redirect '/index.html?lang=en' '/?lang=en'
expect_redirect /blog/ /blog
expect_redirect '/lecon/mat-du-couloir/?a=1' '/lecon/mat-du-couloir?a=1'
expect_redirect /en/ /en
expect_redirect /en/lesson/ /en/lesson

# Une adresse inconnue reçoit la page « introuvable » du site, dans sa langue, sans indexation et sans renvoi.
for path in /inconnu /inconnu/ /js/absent.js /lecon/absente/ /en/inconnu /en-tete; do
    page=$(curl -s -D - "$base$path" | tr -d '\r')
    grep -qi '^HTTP/[0-9.]* 404' <<<"$page" || fail "GET $path : statut inattendu"
    grep -q '<meta name="robots" content="noindex' <<<"$page" || fail "GET $path : la page d'erreur doit être noindex"
    grep -qE '<h1>(Page introuvable|Page not found)</h1>' <<<"$page" || fail "GET $path : page « introuvable » du site absente"
done

# Dates et données structurées : ce que Google lit doit être vrai et complet.
grep -q '/blog/regles-des-echecs</loc><lastmod>' <<<"$sitemap" || fail "GET /sitemap.xml : date de l'article absente"
grep -q '/lecon/mat-du-couloir</loc><lastmod>' <<<"$sitemap" || fail "GET /sitemap.xml : date de la leçon absente"
for path in /blog/regles-des-echecs /lecon/mat-du-couloir /en/lesson/back-rank-mate; do
    grep -q '"@type":"BreadcrumbList"' <<<"$(curl -s "$base$path")" || fail "GET $path : fil d'Ariane absent"
done
grep -q '"dateModified":"' <<<"$(curl -s "$base/blog/regles-des-echecs")" || fail "GET /blog/regles-des-echecs : dateModified absent"

expect_status 404 GET /tournoi/t000000000000
expect_status 404 GET /lecon/absente
expect_status 404 GET /blog/absent
expect_status 405 POST /tournoi
tournament_404=$(curl -s "$base/tournoi/t000000000000")
grep -q 'noindex' <<<"$tournament_404" || fail "GET /tournoi/t000000000000 : la page d'erreur doit être noindex"

# Page publique d'un défi : aperçu de partage lisible sans compte, jamais indexée ; l'image dynamique n'existe que
# si PHP a GD avec FreeType (sinon la page garde l'image fixe du site).
new_session
register_user
api /api/games.php '{"action":"create","mode":"online","tc":null}'
challenge_id=$(grep -o '"id":"[^"]*"' <<<"$body" | head -n1 | cut -d'"' -f4)
challenge_page=$(curl -s -D - "$base/partie/$challenge_id" | tr -d '\r')
grep -qi '^HTTP/[0-9.]* 200' <<<"$challenge_page" || fail "GET /partie/$challenge_id : statut inattendu"
grep -q 'name="robots" content="noindex' <<<"$challenge_page" || fail "GET /partie/$challenge_id : la page d'une partie doit être noindex"
grep -q "href=\"/#/partie/$challenge_id\"" <<<"$challenge_page" || fail "GET /partie/$challenge_id : lien vers la partie absent"
grep -q 'data-copy=' <<<"$challenge_page" || fail "GET /partie/$challenge_id : boutons de partage absents"
og_path=$(grep -o 'og:image" content="[^"]*' <<<"$challenge_page" | sed 's#.*content="https\?://[^/]*##')
if [[ "$og_path" == /og/* ]]; then
    og_headers=$(curl -s -o /dev/null -D - "$base$og_path" | tr -d '\r')
    grep -qi '^HTTP/[0-9.]* 200' <<<"$og_headers" || fail "GET $og_path : statut inattendu"
    grep -qi '^Content-Type: image/jpeg' <<<"$og_headers" || fail "GET $og_path : Content-Type inattendu"
fi
english_challenge=$(curl -s "$base/en/game/$challenge_id")
grep -q "href=\"/?lang=en#/partie/$challenge_id\"" <<<"$english_challenge" || fail "GET /en/game/$challenge_id : lien vers la partie absent"
grep -q 'name="robots" content="noindex' <<<"$english_challenge" || fail "GET /en/game/$challenge_id : la page d'une partie doit être noindex"
expect_status 404 GET /partie/g000000000000
expect_status 404 GET /og/partie/g000000000000.jpg
