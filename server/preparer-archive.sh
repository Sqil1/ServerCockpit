#!/bin/bash
# Géré par ServerCockpit. Prépare une version à installer. À lancer sur votre poste, jamais sur le serveur.
#
#   server/preparer-archive.sh 1.0.0
#
# Part du dernier commit, pas des fichiers en cours : aucun réglage local ne peut entrer dans l'archive.
set -Eeuo pipefail
umask 022

erreur() { printf 'ARRÊT : %s\n' "$*" >&2; exit 1; }
VERSION=${1:-}
[[ $VERSION =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || erreur 'indiquez la version, par exemple 1.0.0.'
cd "$(dirname "$0")/.."
[ -z "$(git status --porcelain)" ] || erreur 'des fichiers ne sont pas commités : ils ne seraient pas dans l'"'"'archive.'

# La date et le numéro du commit : on sait toujours de quel code vient une version installée.
NOM=servercockpit-$VERSION-$(date +%Y%m%d)-$(git rev-parse --short=8 HEAD)
SORTIE=$PWD/var/archives
mkdir -p "$SORTIE"
[ ! -e "$SORTIE/$NOM.tar.gz" ] || erreur "$SORTIE/$NOM.tar.gz existe déjà."
TRAVAIL=$(mktemp -d)
trap 'rm -rf "$TRAVAIL"' EXIT
mkdir "$TRAVAIL/$NOM"
git archive HEAD | tar -x -C "$TRAVAIL/$NOM"

# Les mêmes outils que le développement, dans un conteneur jetable.
docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$TRAVAIL/$NOM:/app" -w /app servercockpit-app sh -euc '
    APP_ENV=prod APP_DEBUG=0 composer install --no-dev --no-scripts --no-interaction --classmap-authoritative -q
    npm ci --silent --no-audit --no-fund
    npm run build >/tmp/build.log 2>&1 || { tail -n 20 /tmp/build.log; exit 1; }
'
cd "$TRAVAIL/$NOM"
# Le serveur ne reçoit que ce qui sert à fonctionner.
rm -rf node_modules tests docs docker assets .github .githooks compose.yaml package.json package-lock.json \
    webpack.config.js phpunit.dist.xml phpstan.dist.neon phpstan-baseline.neon .php-cs-fixer.dist.php .env.test .env.dev CLAUDE.md var
for fichier in vendor/autoload_runtime.php public/build/entrypoints.json public/build/manifest.json bin/console server/installer.sh; do
    [ -s "$fichier" ] || erreur "$fichier manque dans l'archive."
done
[ ! -d vendor/phpunit ] || erreur 'des outils de développement sont dans l'"'"'archive.'
[ -z "$(find . -name '.env*.local')" ] || erreur 'un réglage local est dans l'"'"'archive.'
echo "${NOM#servercockpit-}" >VERSION

cd "$TRAVAIL"
tar --owner=0 --group=0 --numeric-owner --sort=name -czf "$NOM.tar.gz" "$NOM"
sha256sum "$NOM.tar.gz" >"$NOM.tar.gz.sha256"
mv "$NOM.tar.gz" "$NOM.tar.gz.sha256" "$SORTIE/"
cat <<F
Archive prête, avec son empreinte :
  $SORTIE/$NOM.tar.gz
  $SORTIE/$NOM.tar.gz.sha256

À copier sur le serveur, puis, dans le dossier où vous les avez mis :
  sha256sum -c $NOM.tar.gz.sha256 && tar -xzf $NOM.tar.gz && cd $NOM/server
F
