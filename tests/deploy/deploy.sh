#!/usr/bin/env bash
# Contrôle de deploy/o2switch/deploy.sh sur un serveur FTPS local, puis en mode ssh avec un faux ssh :
# les fichiers partent sous un nom provisoire, puis sont renommés ; interrompu, un envoi ne change rien.
#   tests/deploy/deploy.sh
set -uo pipefail

here=$(cd "$(dirname "$0")" && pwd)
winpath() { if command -v cygpath >/dev/null; then cygpath -m "$1"; else printf '%s' "$1"; fi; }
work=$(mktemp -d)
server=
trap '[[ -z $server ]] || kill "$server" 2>/dev/null; rm -rf "$work"' EXIT
failures=0
fail() { echo "ÉCHEC : $*"; failures=$((failures + 1)); }
# content <fichier du site> <texte attendu> <cas>
content() { [[ $(cat "$site/$1" 2>/dev/null) == "$2" ]] || fail "$3 : $1 vaut « $(cat "$site/$1" 2>/dev/null) » au lieu de « $2 »"; }

# Copie du script à côté d'un petit paquet : il prend build/o2switch/ dans son propre dépôt.
repo="$work/depot"
build="$repo/build/o2switch"
mkdir -p "$repo/deploy/o2switch" "$build/public/js" "$build/src/Neuf" "$build/api"
cp "$here/../../deploy/o2switch/deploy.sh" "$repo/deploy/o2switch/"
files=(src/Neuf/Classe.php public/index.html public/js/app.js)
for f in "${files[@]}" api/config.php; do echo "nouveau $f" >"$build/$f"; done
echo '# paquet' >"$build/.htaccess"

reset_site() {
    rm -rf "$site" && mkdir -p "$site/public/js" "$site/api"
    echo 'ancien' | tee "$site/public/index.html" "$site/public/js/app.js" "$site/api/config.php" >/dev/null
    # .htaccess avec le bloc de MultiPHP Manager, que l'envoi doit garder
    printf '%s\n' '# php -- BEGIN cPanel-generated handler' 'php83' '# php -- END cPanel-generated handler' '# ancien' >"$site/.htaccess"
    : >"$work/journal"
    rm -f "$work/journal.refus"
}
deploy() { O2S_HOST=essai.invalid O2S_USER=essai O2S_PASS='m"ot\de passe' CURL_HOME="$(winpath "$work")" bash "$repo/deploy/o2switch/deploy.sh" "$@" >"$work/sortie" 2>&1; }

site="$work/ftp/site"
mkdir -p "$site"
MSYS_NO_PATHCONV=1 openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=essai.invalid \
    -keyout "$(winpath "$work/cle.pem")" -out "$(winpath "$work/cert.pem")" 2>/dev/null
cat "$work/cle.pem" >>"$work/cert.pem"
python=python3
"$python" -c '' 2>/dev/null || python=python
"$python" "$(winpath "$here/ftps_server.py")" "$(winpath "$work/ftp")" "$(winpath "$work/cert.pem")" \
    "$(winpath "$work/journal")" "$(winpath "$work/port")" 2>"$work/serveur" &
server=$!
for _ in $(seq 1 100); do [[ -s $work/port ]] && break; sleep 0.1; done
[[ -s $work/port ]] || { echo "Le serveur d'essai ne démarre pas :"; cat "$work/serveur"; exit 1; }
# Certificat d'essai accepté, adresse fictive menée ici, nouvelles tentatives écourtées.
printf 'insecure\nretry-max-time = 1\nconnect-to = "essai.invalid:21:127.0.0.1:%s"\n' "$(cat "$work/port")" >"$work/.curlrc"
export O2S_DIR=site

# 1. Tout le paquet
reset_site
deploy || { fail 'envoi complet refusé'; cat "$work/sortie"; }
for f in "${files[@]}"; do content "$f" "nouveau $f" 'envoi complet'; done
content api/config.php ancien 'envoi complet : config.php reste au serveur'
grep -q '^php83$' "$site/.htaccess" && grep -q '^# paquet$' "$site/.htaccess" || fail 'envoi complet : .htaccess'
[[ -z $(find "$site" -name '.envoi-*') ]] || fail 'envoi complet : fichiers provisoires laissés'
grep '^STOR ' "$work/journal" | grep -qv '/\.envoi-[^/]*$' && fail 'un fichier du site est écrit directement'
[[ $(cut -d' ' -f1 "$work/journal" | uniq | tr '\n' ' ') == 'STOR RNTO ' ]] || fail 'les renommages attendent la fin des envois'

# 2. Quelques fichiers, dans l'ordre demandé
reset_site
deploy public/js/app.js src/Neuf/Classe.php || fail 'envoi choisi refusé'
content public/index.html ancien 'envoi choisi'
[[ $(grep '^RNTO ' "$work/journal" | tr '\n' ' ') == 'RNTO /site/public/js/app.js RNTO /site/src/Neuf/Classe.php ' ]] || fail 'ordre des renommages'

# 3. Le deuxième envoi échoue : le site ne change pas, même pour le premier fichier déjà parti
reset_site
echo '.envoi-app.js' >"$work/journal.refus"
deploy public/index.html public/js/app.js && fail 'un envoi refusé doit rendre un code d’erreur'
content public/index.html ancien 'envoi interrompu'
content public/js/app.js ancien 'envoi interrompu'
grep -q "aucun fichier du site n'a changé" "$work/sortie" || fail 'envoi interrompu : message'

# 4. Un renommage échoue : le script le dit ; relancé, il termine
reset_site
echo '/js/app.js' >"$work/journal.refus"
deploy public/index.html public/js/app.js && fail 'un renommage refusé doit rendre un code d’erreur'
content public/js/app.js ancien 'remplacement interrompu'
grep -q 'Relancer la même commande' "$work/sortie" || fail 'remplacement interrompu : message'
rm "$work/journal.refus"
deploy public/index.html public/js/app.js || fail 'relance refusée'
content public/index.html 'nouveau public/index.html' relance
content public/js/app.js 'nouveau public/js/app.js' relance
[[ -z $(find "$site" -name '.envoi-*') ]] || fail 'relance : fichiers provisoires laissés'

# 5. Mode ssh : un faux ssh lance la commande ici, dans un dossier personnel d'essai
mkdir -p "$work/bin" "$work/ssh"
printf '#!/usr/bin/env bash\nHOME="%s" exec bash -c "$2"\n' "$work/ssh" >"$work/bin/ssh"
chmod +x "$work/bin/ssh"
site="$work/ssh/site"
reset_site
O2S_MODE=ssh PATH="$work/bin:$PATH" deploy || { fail 'envoi ssh refusé'; cat "$work/sortie"; }
for f in "${files[@]}"; do content "$f" "nouveau $f" ssh; done
content api/config.php ancien 'ssh : config.php reste au serveur'
grep -q '^php83$' "$site/.htaccess" && grep -q '^# paquet$' "$site/.htaccess" || fail 'ssh : .htaccess'
[[ -z $(find "$site" -name '.envoi-*') ]] || fail 'ssh : fichiers provisoires laissés'

if ((failures > 0)); then echo "$failures échec(s)"; exit 1; fi
echo "Envoi o2switch : tout est bon."
