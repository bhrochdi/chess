#!/usr/bin/env bash
# Contrôle des adresses des mutualisés : le .htaccess racine, servi par un Apache local sur un petit site.
#   tests/deploy/htaccess.sh [fichier]     # par défaut deploy/ovh/.htaccess ; sinon build/o2switch/.htaccess
# APACHE et APACHE_MODULES : programme et dossier des modules, s'ils ne sont pas trouvés seuls.
set -uo pipefail

here=$(cd "$(dirname "$0")" && pwd)
htaccess=${1:-$here/../../deploy/ovh/.htaccess}
winpath() { if command -v cygpath >/dev/null; then cygpath -m "$1"; else printf '%s' "$1"; fi; }
apache=${APACHE:-$(command -v apache2 || command -v httpd)} || { echo "Apache introuvable : définir APACHE." >&2; exit 1; }
modules=${APACHE_MODULES:-/usr/lib/apache2/modules}
port=${PORT:-8399}
work=$(mktemp -d)
server=
trap '[[ -z $server ]] || kill "$server" 2>/dev/null; wait 2>/dev/null; rm -rf "$work"' EXIT
failures=0

# Sans PHP : api/pages.php est servi comme un texte, ce qui suffit à savoir où mène une adresse.
site="$work/site"
mkdir -p "$site/public/js" "$site/api" "$site/src"
cp "$htaccess" "$site/.htaccess"
echo accueil >"$site/public/index.html"
echo script >"$site/public/js/app.js"
echo pages >"$site/api/pages.php"
echo secret >"$site/src/Classe.php"
echo 'text/html html' >"$work/mime.types"

{
    # mod_mime est nécessaire : sans lui, Apache pour Windows plante en servant l'accueil.
    for m in mpm_event authz_core dir mime rewrite; do
        [[ -f $modules/mod_$m.so ]] && echo "LoadModule ${m}_module \"$(winpath "$modules")/mod_$m.so\""
    done
    cat <<CONF
ServerRoot "$(winpath "$work")"
ServerName localhost
Listen 127.0.0.1:$port
TypesConfig "$(winpath "$work")/mime.types"
PidFile "$(winpath "$work")/httpd.pid"
ErrorLog "$(winpath "$work")/error.log"
DocumentRoot "$(winpath "$site")"
<Directory "$(winpath "$site")">
    AllowOverride All
    Require all granted
</Directory>
CONF
} >"$work/httpd.conf"
"$apache" -DFOREGROUND -f "$(winpath "$work/httpd.conf")" >"$work/sortie.log" 2>&1 &
server=$!
ready=
for _ in $(seq 1 30); do
    curl -s -m 2 -o /dev/null "http://127.0.0.1:$port/" && { ready=1; break; }
    sleep 0.5
done
if [[ -z $ready ]]; then
    echo "Apache ne démarre pas :" >&2
    cat "$work/sortie.log" "$work/error.log" >&2 2>/dev/null
    exit 1
fi

# check <hôte> <adresse> <statut> <renvoi ou contenu attendu ; vide : pas contrôlé>
check() {
    local got
    got=$(curl -s -m 10 -o "$work/corps" -w '%{http_code} %{redirect_url}' -H "Host: $1" "http://127.0.0.1:$port$2")
    [[ $3 == 200 ]] && got="${got%% *} $(cat "$work/corps")"
    [[ -z $4 ]] && got=${got%% *}
    [[ $got == "$3${4:+ $4}" ]] || { echo "ÉCHEC : $1$2 donne « $got » au lieu de « $3${4:+ $4} »"; failures=$((failures + 1)); }
}
# stays <adresse> : reste sur www (servie, ou seulement passée en HTTPS)
stays() {
    local got
    got=$(curl -s -m 10 -o /dev/null -w '%{http_code} %{redirect_url}' -H 'Host: www.le-cercle.space' "http://127.0.0.1:$port$1")
    [[ $got != 000* && $got != *//le-cercle.space* ]] || { echo "ÉCHEC : www$1 donne « $got »"; failures=$((failures + 1)); }
}

check www.le-cercle.space / 301 https://le-cercle.space/
check WWW.Le-Cercle.space /en/lesson/pin 301 https://le-cercle.space/en/lesson/pin
check www.le-cercle.space '/?lang=en&confirmer=abc' 301 'https://le-cercle.space/?lang=en&confirmer=abc'
check www.le-cercle.space /js/app.js 301 https://le-cercle.space/js/app.js
stays /api/pages.php
stays /.well-known/acme-challenge/jeton
check le-cercle.space /en 301 https://le-cercle.space/en   # HTTP vers HTTPS

# Une autre adresse est servie telle quelle. Avec son port : sans lui, Apache se dit sur le port 80 (règle HTTPS d'OVH).
other=essai.example:$port
check "$other" / 200 accueil
check "$other" /js/app.js 200 script
for page in /sitemap.xml /tournoi /lecon/le-clouage /en /en/lesson/pin /og/en/partie/g1.jpg; do check "$other" "$page" 200 pages; done
for hidden in /src/Classe.php /public/index.html /inconnu; do check "$other" "$hidden" 404 ''; done

if ((failures)); then
    tail -5 "$work/error.log" "$work/sortie.log" 2>/dev/null
    echo "$failures échec(s)"
    exit 1
fi
echo "Adresses des mutualisés : OK"
