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
secure_port=$((port + 1))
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
mkdir -p "$site/public/.well-known"
echo preuve >"$site/public/.well-known/preuve"
# Cet Apache n'a pas de certificat : une copie du site, sans le passage en HTTPS, montre
# ce que devient une requête arrivée en HTTPS (règles relues après chaque passage interne).
https_site="$work/https"
cp -r "$site" "$https_site"
awk '/^# HTTPS obligatoire/ { skip = 1 } /^$/ { skip = 0 } !skip' "$htaccess" >"$https_site/.htaccess"
cmp -s "$htaccess" "$https_site/.htaccess" && { echo "Bloc « HTTPS obligatoire » introuvable." >&2; exit 1; }

{
    # mod_mime est nécessaire : sans lui, Apache pour Windows plante en servant l'accueil.
    for m in mpm_event authz_core dir mime rewrite; do
        [[ -f $modules/mod_$m.so ]] && echo "LoadModule ${m}_module \"$(winpath "$modules")/mod_$m.so\""
    done
    cat <<CONF
ServerRoot "$(winpath "$work")"
ServerName localhost
Listen 127.0.0.1:$port
Listen 127.0.0.1:$secure_port
TypesConfig "$(winpath "$work")/mime.types"
PidFile "$(winpath "$work")/httpd.pid"
ErrorLog "$(winpath "$work")/error.log"
DocumentRoot "$(winpath "$site")"
# Page d'erreur de cPanel, cherchée par un passage interne.
ErrorDocument 404 /404.shtml
<Directory "$(winpath "$work")">
    AllowOverride All
    Require all granted
</Directory>
<VirtualHost 127.0.0.1:$secure_port>
    DocumentRoot "$(winpath "$https_site")"
</VirtualHost>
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

# check <hôte> <adresse> <statut> <renvoi ou contenu attendu ; vide : pas contrôlé> [port]
check() {
    local got
    got=$(curl -s -m 10 -o "$work/corps" -w '%{http_code} %{redirect_url}' -H "Host: $1" "http://127.0.0.1:${5:-$port}$2")
    [[ $3 == 200 ]] && got="${got%% *} $(cat "$work/corps")"
    [[ -z $4 ]] && got=${got%% *}
    [[ $got == "$3${4:+ $4}" ]] || { echo "ÉCHEC : $1$2 donne « $got » au lieu de « $3${4:+ $4} »"; failures=$((failures + 1)); }
}
# secure <adresse> <statut> <renvoi ou contenu> : www, requête arrivée en HTTPS
secure() { check www.le-cercle.space "$1" "$2" "$3" "$secure_port"; }

check www.le-cercle.space / 301 https://le-cercle.space/
check WWW.Le-Cercle.space /en/lesson/pin 301 https://le-cercle.space/en/lesson/pin
check www.le-cercle.space '/?lang=en&confirmer=abc' 301 'https://le-cercle.space/?lang=en&confirmer=abc'
check www.le-cercle.space /js/app.js 301 https://le-cercle.space/js/app.js
secure / 301 https://le-cercle.space/
secure '/en/lesson/pin?x=1' 301 'https://le-cercle.space/en/lesson/pin?x=1'
secure /inconnu 301 https://le-cercle.space/inconnu
# Les deux exceptions restent sur www, que le fichier existe ou non.
secure /api/pages.php 200 pages
secure /api/absent.php 404 ''
secure /.well-known/preuve 200 preuve
secure /.well-known/acme-challenge/jeton 404 ''
check le-cercle.space /en 301 https://le-cercle.space/en   # HTTP vers HTTPS

# Une autre adresse est servie telle quelle. Avec son port : sans lui, Apache se dit sur le port 80 (règle HTTPS d'OVH).
other=essai.example:$port
check "$other" / 200 accueil
check "$other" /js/app.js 200 script
for page in /sitemap.xml /confidentialite /conditions /en/terms /tournoi /probleme /en/puzzle /lecon/le-clouage /en /en/lesson/pin /og/en/partie/g1.jpg; do check "$other" "$page" 200 pages; done
# L'accueil n'a qu'une adresse ; ce qui n'existe pas, ou ne se sert pas, reçoit la page « introuvable » de api/pages.php.
check "$other" /index.html 301 "http://$other/"
check "$other" '/index.html?lang=en' 301 "http://$other/?lang=en"
for missing in /inconnu /src/Classe.php /js/absent.js /en-tete /tournoi/a/b /.well-known-non; do check "$other" "$missing" 200 pages; done
for hidden in /public/index.html /public/ /api/absent.php /.well-known/acme-challenge/jeton; do check "$other" "$hidden" 404 ''; done

if ((failures)); then
    tail -5 "$work/error.log" "$work/sortie.log" 2>/dev/null
    echo "$failures échec(s)"
    exit 1
fi
echo "Adresses des mutualisés : OK"
