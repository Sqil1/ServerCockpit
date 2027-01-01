#!/bin/bash
# Géré par ServerCockpit. Vérifie une archive, l'ouvre, puis laisse la main aux scripts de la nouvelle version.
#
#   sudo servercockpit-mise-a-jour ~/servercockpit-DATE-HEURE-COMMIT.tar.gz
#
# Ce fichier marche seul : à la première installation, le serveur n'a encore rien d'autre.
set -Eeuo pipefail
umask 022
export LC_ALL=C.UTF-8 PATH=/usr/sbin:/usr/bin:/sbin:/bin
DEPOT=/root/servercockpit-installation

erreur() { trap - ERR; printf 'ARRÊT : %s\n' "$*" >&2; exit 1; }
trap 'erreur "une commande a échoué (ouvrir.sh, ligne $LINENO). Rien n'"'"'a été installé."' ERR

ouvrir() {
    local archive=${1:-} nom attendue
    [ "$(id -u)" = 0 ] || erreur 'ce script se lance en root (avec sudo).'
    [ $# = 1 ] || erreur 'indiquez l'"'"'archive, et elle seule. Par exemple : sudo servercockpit-mise-a-jour ~/servercockpit-DATE-HEURE-COMMIT.tar.gz'
    [[ $(basename "$archive") =~ ^(servercockpit-[0-9]{8}-[0-9]{6}-[0-9a-f]{12})\.tar\.gz$ ]] || erreur 'ce n'"'"'est pas le nom d'"'"'une archive de ServerCockpit.'
    nom=${BASH_REMATCH[1]}
    [ -f "$archive" ] || erreur "$archive est introuvable."
    [ -f "$archive.sha256" ] || erreur "l'empreinte $archive.sha256 manque. Envoyez de nouveau l'archive avec bin/deployer-construire."

    exec 9>/run/lock/servercockpit.lock
    flock -n 9 || erreur 'un autre script de ServerCockpit est en cours.'
    export SERVERCOCKPIT_VERROU=1

    # Jamais dans /tmp : ce dossier n'est ouvert qu'à root. C'est la copie de root qui est vérifiée, puis ouverte.
    install -d -m 700 -o root -g root "$DEPOT"
    attendue=$(head -c 64 "$archive.sha256" | tr -d '\0')
    cp "$archive" "$DEPOT/archive.partiel"
    if [[ ! $attendue =~ ^[0-9a-f]{64}$ ]] || [ "$(sha256sum <"$DEPOT/archive.partiel" | cut -d' ' -f1)" != "$attendue" ]; then
        rm -f "$DEPOT/archive.partiel"
        erreur 'l'"'"'archive ne correspond pas à son empreinte : elle est abîmée ou incomplète. Envoyez-la de nouveau avec bin/deployer-construire.'
    fi
    mv -f "$DEPOT/archive.partiel" "$DEPOT/$nom.tar.gz"
    printf '%s  %s.tar.gz\n' "$attendue" "$nom" >"$DEPOT/$nom.tar.gz.sha256"
    tar -tzf "$DEPOT/$nom.tar.gz" >"$DEPOT/contenu"
    ! grep -qvE "^$nom/" "$DEPOT/contenu" && ! grep -qE '(^|/)\.\.(/|$)' "$DEPOT/contenu" || erreur 'l'"'"'archive contient des fichiers hors de son dossier. Elle n'"'"'est pas ouverte.'
    rm -rf "${DEPOT:?}/${nom:?}"
    tar -xzf "$DEPOT/$nom.tar.gz" -C "$DEPOT" --no-same-owner --no-same-permissions
    [ -s "$DEPOT/$nom/server/deployer.sh" ] || erreur 'l'"'"'archive est incomplète.'
    printf 'Archive entière : %s\n' "$nom"
    exec bash "$DEPOT/$nom/server/deployer.sh" "$archive"
}
# Tout est dans une fonction : un fichier coupé en route ne lance rien.
ouvrir "$@"
