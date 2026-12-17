#!/usr/bin/env bash
# Envoie le paquet build/o2switch/ (php deploy/ovh/package.php --cible=o2switch)
# dans le dossier du domaine sur o2switch.
#
#   deploy/o2switch/deploy.sh [--essai] [chemin…]
#
# Sans chemin : tout le paquet. Avec des chemins (relatifs à build/o2switch/,
# par exemple public/index.html) : ces fichiers seulement, dans l'ordre donné.
# --essai affiche ce qui partirait, sans rien envoyer ni lire sur le serveur.
#
# Identifiants lus dans l'environnement, jamais dans le dépôt :
#   O2S_HOST  serveur o2switch (nom affiché dans cPanel)
#   O2S_USER  compte FTP (compte dédié deploy@<domaine>, dont la racine est le
#             dossier du domaine : O2S_DIR=.) ou compte cPanel
#   O2S_PASS  mot de passe FTP (mode ftp seulement)
#   O2S_DIR   dossier du domaine, relatif à la racine du compte FTP (défaut : le-cercle.space)
#   O2S_MODE  ftp (défaut, FTPS sur le port 21) ou ssh (IP autorisée dans
#             cPanel > Autorisation SSH, clé chargée dans l'agent ou ~/.ssh)
#
# Jamais envoyé : api/config.php (il vit sur le serveur). Le .htaccess racine
# garde le bloc « cPanel-generated handler » que MultiPHP Manager y écrit (version
# de PHP du domaine). Rien n'est supprimé sur le serveur : un fichier retiré du
# paquet se supprime à la main.
set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd)
build="$root/build/o2switch"
dry=0
if [[ ${1:-} == --essai ]]; then dry=1; shift; fi

[[ -d $build ]] || { echo "build/o2switch/ absent : lancer php deploy/ovh/package.php --cible=o2switch" >&2; exit 2; }
dir=${O2S_DIR:-le-cercle.space}
mode=${O2S_MODE:-ftp}
[[ $dir =~ ^[A-Za-z0-9._/-]+$ && $dir != /* && $dir != *..* ]] || { echo "O2S_DIR invalide : $dir" >&2; exit 2; }
[[ $mode == ftp || $mode == ssh ]] || { echo "O2S_MODE : ftp ou ssh" >&2; exit 2; }

# Liste des fichiers, relatifs au paquet.
files=()
if (($# > 0)); then
    for f in "$@"; do
        [[ -f $build/$f ]] || { echo "Absent du paquet : $f" >&2; exit 2; }
        files+=("$f")
    done
else
    while IFS= read -r f; do files+=("${f#./}"); done < <(cd "$build" && find . -type f | LC_ALL=C sort)
fi
kept=()
for f in "${files[@]}"; do
    [[ $f =~ ^[A-Za-z0-9._/-]+$ ]] || { echo "Nom de fichier inattendu : $f" >&2; exit 2; }
    if [[ $f =~ ^api/config[^/]*\.php$ ]]; then echo "Ignoré (reste sur le serveur) : $f"; continue; fi
    kept+=("$f")
done
files=("${kept[@]}")

echo "${#files[@]} fichier(s) vers ~/$dir ($mode)"
if ((dry)); then printf '  %s\n' "${files[@]}"; exit 0; fi

: "${O2S_HOST:?O2S_HOST manquant}" "${O2S_USER:?O2S_USER manquant}"
[[ $O2S_HOST =~ ^[A-Za-z0-9.-]+$ && $O2S_USER =~ ^[A-Za-z0-9._@-]+$ ]] || { echo "O2S_HOST ou O2S_USER invalide" >&2; exit 2; }

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
chmod 700 "$tmp"
# curl de Windows (Git Bash) veut des chemins C:/…, pas /c/….
winpath() { if command -v cygpath >/dev/null; then cygpath -m "$1"; else printf '%s' "$1"; fi; }

if [[ $mode == ftp ]]; then
    : "${O2S_PASS:?O2S_PASS manquant}"
    cfg="$tmp/curl.cfg"
    esc() { local s=${1//\\/\\\\}; printf '"%s"' "${s//\"/\\\"}"; }
    { echo "user = $(esc "$O2S_USER:$O2S_PASS")"; echo 'ssl-reqd'; echo 'silent'; echo 'show-error'; } > "$cfg"
    chmod 600 "$cfg"
    base="ftp://$O2S_HOST/$dir"
    fetch_remote() { curl -K "$(winpath "$cfg")" "$base/$1" -o "$(winpath "$2")" 2>/dev/null || : > "$2"; }
else
    target="$O2S_USER@$O2S_HOST"
    fetch_remote() { ssh "$target" "cat ~/$dir/$1 2>/dev/null" > "$2" || : > "$2"; }
fi

# .htaccess racine : le bloc de MultiPHP Manager présent sur le serveur, puis celui du paquet.
staged_htaccess=""
for f in "${files[@]}"; do
    if [[ $f == .htaccess ]]; then
        fetch_remote .htaccess "$tmp/remote.htaccess"
        staged_htaccess="$tmp/htaccess"
        { sed -n '/^# php -- BEGIN cPanel-generated handler/,/^# php -- END cPanel-generated handler/p' "$tmp/remote.htaccess"
          echo; cat "$build/.htaccess"; } > "$staged_htaccess"
        grep -q 'cPanel-generated handler' "$staged_htaccess" \
            && echo "Bloc MultiPHP Manager conservé." \
            || echo "Aucun bloc MultiPHP Manager sur le serveur : la version PHP par défaut s'applique." >&2
    fi
done
local_of() { if [[ $1 == .htaccess && -n $staged_htaccess ]]; then printf '%s' "$staged_htaccess"; else printf '%s' "$build/$1"; fi; }

if [[ $mode == ftp ]]; then
    up="$tmp/upload.cfg"
    cp "$cfg" "$up"
    # Une coupure (connexion réinitialisée) est retentée ; un échec persistant arrête l'envoi
    # avec un code d'erreur, au lieu de passer en silence au fichier suivant.
    printf '%s\n' ftp-create-dirs 'retry = 3' retry-all-errors fail-early >> "$up"
    for f in "${files[@]}"; do
        echo "upload-file = $(esc "$(winpath "$(local_of "$f")")")"
        echo "url = \"$base/$f\""
    done >> "$up"
    curl -K "$(winpath "$up")"
else
    others=()
    for f in "${files[@]}"; do [[ $f == .htaccess ]] || others+=("$f"); done
    if ((${#others[@]} > 0)); then
        tar -C "$build" -cf - "${others[@]}" | ssh "$target" "mkdir -p ~/$dir && tar -xf - -C ~/$dir"
    fi
    if [[ -n $staged_htaccess ]]; then ssh "$target" "cat > ~/$dir/.htaccess" < "$staged_htaccess"; fi
fi
echo "Envoi terminé."
