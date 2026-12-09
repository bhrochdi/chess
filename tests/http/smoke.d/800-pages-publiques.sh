# Pages publiques et plan du site : lisibles sans compte ni JavaScript, avec leurs balises de référencement.
sitemap=$(curl -s -D - "$base/sitemap.xml" | tr -d '\r')
grep -qi '^HTTP/[0-9.]* 200' <<<"$sitemap" || fail "GET /sitemap.xml : statut inattendu"
grep -qi '^Content-Type: application/xml' <<<"$sitemap" || fail "GET /sitemap.xml : Content-Type inattendu"
for path in / /tournoi /lecon /aide /lecon/mat-du-couloir; do
    grep -q "<loc>[^<]*$path</loc>" <<<"$sitemap" || fail "GET /sitemap.xml : $path absent"
done

for path in /tournoi /lecon /aide /lecon/mat-du-couloir; do
    page=$(curl -s -D - "$base$path" | tr -d '\r')
    grep -qi '^HTTP/[0-9.]* 200' <<<"$page" || { fail "GET $path : statut inattendu"; continue; }
    grep -q '<title>[^<]\+ — Le Cercle</title>' <<<"$page" || fail "GET $path : titre absent"
    grep -q '<meta name="description" content="[^"]\+">' <<<"$page" || fail "GET $path : description absente"
    grep -q "<link rel=\"canonical\" href=\"[^\"]*$path\">" <<<"$page" || fail "GET $path : canonical absent"
    grep -q '<meta property="og:title"' <<<"$page" || fail "GET $path : Open Graph absent"
    grep -qi '^Set-Cookie:' <<<"$page" && fail "GET $path : cookie posé par une page publique"
done
help_page=$(curl -s "$base/aide")
grep -q '"@type":"FAQPage"' <<<"$help_page" || fail "GET /aide : données FAQPage absentes"

expect_status 404 GET /tournoi/t000000000000
expect_status 404 GET /lecon/absente
expect_status 405 POST /tournoi
tournament_404=$(curl -s "$base/tournoi/t000000000000")
grep -q 'noindex' <<<"$tournament_404" || fail "GET /tournoi/t000000000000 : la page d'erreur doit être noindex"
