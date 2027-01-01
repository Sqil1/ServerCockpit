# Géré par ServerCockpit. Fonctions communes aux scripts du serveur. Ce fichier est lu par eux, il ne se lance pas seul.
# shellcheck shell=bash disable=SC2034
set -Eeuo pipefail
# « … | poser » s'exécute ici et non à part : on sait ainsi si un fichier a changé.
shopt -s lastpipe
umask 022
export LC_ALL=C.UTF-8 PATH=/usr/sbin:/usr/bin:/sbin:/bin
unset CDPATH

MARQUE='Géré par ServerCockpit'
REGLAGES=/etc/servercockpit
CODE=/opt/servercockpit
DONNEES=/var/lib/servercockpit-app
OUTILS=/usr/local/lib/servercockpit
COPIES=/var/backups/servercockpit
ETAT=/var/lib/servercockpit-installation
ICI=$(cd "$(dirname "${BASH_SOURCE[1]}")" && pwd -P)
# Nom du compte système, du compte PostgreSQL et de la base.
APP=servercockpit
MIGRATION=servercockpit_migration
INTERFACE=servercockpit0
VERIFIER=0

dire() { printf '%s\n' "$*"; }
titre() { printf '\n== %s\n' "$*"; }
erreur() { trap - ERR; printf 'ARRÊT : %s\n' "$*" >&2; exit 1; }
# La commande n'est pas affichée : on ne sait jamais ce qu'elle contient.
trap 'erreur "une commande a échoué ($(basename "${BASH_SOURCE[0]}"), ligne $LINENO). Rien de plus n'"'"'a été fait."' ERR

# Les deux réglages qui peuvent attendre. Tant qu'ils manquent, chaque script le dit.
SANS_RAPPEL=${SERVERCOCKPIT_VERROU:-}
rappeler_reglages() {
    [ -f "$REGLAGES/rclone.conf" ] || dire '  RAPPEL : les sauvegardes restent sur ce serveur. Une panne les perdrait. Pour les copier chez OVH : sudo servercockpit-reglages ovh'
    [ -f "$REGLAGES/courriel.env" ] || dire '  RAPPEL : aucun courriel ne part si une sauvegarde échoue. Pour le régler : sudo servercockpit-reglages courriel'
}

TRAVAIL=''
# Durée d'attente, en secondes, si un autre script est en cours.
ATTENTE=0
preparer_script() {
    [ "$(id -u)" = 0 ] || erreur 'ce script se lance en root (avec sudo).'
    # shellcheck disable=SC1091
    [ "$(. /etc/os-release && echo "$ID$VERSION_ID")" = debian13 ] || erreur 'prévu pour Debian 13 seulement.'
    TRAVAIL=$(mktemp -d)
    trap 'rm -rf "$TRAVAIL"' EXIT
    [ -n "$SANS_RAPPEL" ] || rappeler_reglages
    [ "$VERIFIER" = 0 ] || { dire 'Mode « --verifier » : rien n'"'"'est changé.'; return 0; }
    # Un seul de ces scripts à la fois. Le verrou reste à celui qui a lancé les autres.
    if [ -z "${SERVERCOCKPIT_VERROU:-}" ]; then
        exec 9>/run/lock/servercockpit.lock
        flock -w "$ATTENTE" 9 || erreur 'un autre script de ServerCockpit est en cours.'
        export SERVERCOCKPIT_VERROU=1
    fi
}

# agir "ce qui est fait" commande... : en mode « --verifier », le dit sans le faire.
agir() {
    local texte=$1
    shift
    if [ "$VERIFIER" = 1 ]; then
        dire "  ferait : $texte"
    else
        "$@"
        dire "  fait : $texte"
    fi
}

deja() { dire "  déjà fait : $*"; }

# S'arrête sans un « oui » tapé au clavier. À appeler avant le premier changement.
demander_accord() {
    local reponse=''
    [ -t 0 ] || erreur 'votre accord est nécessaire : lancez ce script dans un terminal. Rien n'"'"'a été changé.'
    IFS= read -rp "  $1 Tapez oui pour continuer : " reponse || true
    [ "$reponse" = oui ] || erreur 'sans votre accord, rien n'"'"'a été changé.'
}

# Lit un réglage sans exécuter le fichier.
reglage() {
    local fichier=$REGLAGES/installation.conf
    [ -f "$fichier" ] || erreur "$fichier manque. Il est créé par la première installation : voir docs/INSTALLATION.md."
    sed -n "s/^$1=//p" "$fichier" | tail -n 1
}

lire_domaine() {
    DOMAINE=$(reglage DOMAINE)
    [[ $DOMAINE =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]] || erreur 'DOMAINE est vide ou mal écrit dans installation.conf.'
    [[ $DOMAINE != *.example ]] || [ -n "${SERVERCOCKPIT_ESSAI:-}" ] || erreur 'DOMAINE a encore sa valeur d'"'"'exemple dans installation.conf.'
}

# Réseau et adresse du VPN, écrits par installer-vpn.sh.
lire_vpn() {
    local fichier=$REGLAGES/vpn.conf
    [ -f "$fichier" ] || erreur 'le VPN n'"'"'est pas installé. Lancez d'"'"'abord installer-vpn.sh.'
    VPN_RESEAU=$(sed -n 's/^VPN_RESEAU=//p' "$fichier")
    VPN_ADRESSE=$(sed -n 's/^VPN_ADRESSE=//p' "$fichier")
    VPN_PORT=$(sed -n 's/^VPN_PORT=//p' "$fichier")
    [[ $VPN_RESEAU =~ ^[0-9.]+/24$ && $VPN_ADRESSE =~ ^[0-9.]+$ && $VPN_PORT =~ ^[0-9]+$ ]] || erreur "$fichier est abîmé."
}

a_nous() { [ -f "$1" ] && [ ! -L "$1" ] && grep -qF "$MARQUE" <<<"$(head -n 3 "$1")"; }

# Arrête tout avant le premier changement si un fichier à écrire appartient à quelqu'un d'autre.
verifier_fichiers() {
    local fichier
    for fichier in "$@"; do
        [ ! -e "$fichier" ] && [ ! -L "$fichier" ] || a_nous "$fichier" || erreur "$fichier existe déjà et n'a pas été créé par ces scripts. Il n'est pas touché."
    done
}

# poser FICHIER DROITS PROPRIÉTAIRE:GROUPE < contenu. Ne change rien si le contenu est le même. CHANGE=1 s'il change.
CHANGE=0
declare -A AVANT=()
poser() {
    local fichier=$1 droits=$2 proprietaire=$3 nouveau
    nouveau=$(mktemp "$TRAVAIL/fichier.XXXXXX")
    cat >"$nouveau"
    grep -qF "$MARQUE" <<<"$(head -n 3 "$nouveau")" || erreur "contenu sans marque pour $fichier."
    verifier_fichiers "$fichier"
    if [ -f "$fichier" ] && cmp -s "$nouveau" "$fichier" && [ "$(stat -c '%a %U:%G' "$fichier")" = "${droits#0} $proprietaire" ]; then
        deja "$fichier"
        return 0
    fi
    CHANGE=1
    [ "$VERIFIER" = 0 ] || { dire "  ferait : écrire $fichier"; return 0; }
    if [ -f "$fichier" ]; then
        cp -p "$fichier" "$nouveau.avant"
        AVANT[$fichier]=$nouveau.avant
    else
        AVANT[$fichier]=absent
    fi
    install -d -m 755 "$(dirname "$fichier")"
    install -m "$droits" -o "${proprietaire%:*}" -g "${proprietaire#*:}" "$nouveau" "$fichier.nouveau"
    mv -f "$fichier.nouveau" "$fichier"
    dire "  fait : $fichier"
}

# Remet un fichier posé par ce passage dans son état d'avant.
reprendre() {
    local ancien=${AVANT[$1]:-}
    case "$ancien" in
        '') ;;
        absent) rm -f "$1" ;;
        *) cp -p "$ancien" "$1" ;;
    esac
}

dossier() { # dossier CHEMIN DROITS PROPRIÉTAIRE:GROUPE
    if [ -d "$1" ] && [ "$(stat -c '%a %U:%G' "$1")" = "$2 $3" ]; then return 0; fi
    agir "dossier $1" install -d -m "$2" -o "${3%:*}" -g "${3#*:}" "$1"
}

paquet_present() { [ "$(dpkg-query -W -f '${db:Status-Status}' "$1" 2>/dev/null)" = installed ]; }

# Installe seulement ce qui manque. Refuse si Debian veut mettre à jour ou retirer quoi que ce soit.
installer_paquets() {
    local manque=() paquet plan bloque=/usr/sbin/policy-rc.d
    for paquet in "$@"; do
        paquet_present "$paquet" || manque+=("$paquet")
    done
    if [ "${#manque[@]}" = 0 ]; then
        deja "paquets $*"
        return 0
    fi
    if [ "$VERIFIER" = 1 ]; then
        dire "  ferait : installer ${manque[*]}, sans mettre à jour ni redémarrer autre chose"
        return 0
    fi
    if a_nous "$bloque"; then
        # Un de ces scripts a été coupé net pendant un ajout. Le fichier est encore là : rien ne redémarre en finissant.
        dire '  un ajout de paquets avait été coupé : il est terminé d'"'"'abord'
        dpkg --configure -a </dev/null >"$TRAVAIL/apt.log" 2>&1 || { tail -n 20 "$TRAVAIL/apt.log" >&2; false; }
        rm -f "$bloque"
    fi
    [ ! -e "$bloque" ] || erreur "$bloque existe déjà. Un autre outil s'en sert : rien n'est installé."
    [ -z "$(dpkg --audit)" ] || erreur 'des paquets Debian sont à moitié installés. Voyez « dpkg --audit » et réparez-les d'"'"'abord.'
    apt-get update -q >/dev/null
    plan=$(apt-get install -s --no-install-recommends --no-upgrade "${manque[@]}")
    if grep -qE '^Remv |^Inst [^ ]+ \[' <<<"$plan"; then
        grep -E '^Remv |^Inst [^ ]+ \[' <<<"$plan" >&2
        erreur 'Debian voudrait mettre à jour ou retirer les paquets ci-dessus. Rien n'"'"'a été installé.'
    fi
    # Ajouter une extension PHP fait redémarrer php-fpm, donc les autres applications. Ce fichier l'empêche, le temps de l'ajout.
    trap 'rm -f /usr/sbin/policy-rc.d; rm -rf "$TRAVAIL"' EXIT
    printf '#!/bin/sh\n# %s, le temps d'"'"'une installation.\nexit 101\n' "$MARQUE" >"$bloque"
    chmod 755 "$bloque"
    DEBIAN_FRONTEND=noninteractive NEEDRESTART_SUSPEND=1 apt-get install -y -q --no-install-recommends --no-upgrade \
        -o Dpkg::Options::=--force-confold "${manque[@]}" </dev/null >"$TRAVAIL/apt.log" 2>&1 || { tail -n 20 "$TRAVAIL/apt.log" >&2; false; }
    rm -f "$bloque"
    trap 'rm -rf "$TRAVAIL"' EXIT
    dire "  fait : paquets ${manque[*]}"
}

# --- PostgreSQL -------------------------------------------------------------------------------------------------

lire_postgres() {
    local lignes
    lignes=$(pg_lsclusters -h | awk '$1 == 17 && $4 ~ /^online/ { print $2, $3 }')
    [[ $lignes =~ ^[A-Za-z0-9_.-]+\ [0-9]+$ ]] || erreur 'il faut exactement un PostgreSQL 17 en marche.'
    PG_GRAPPE=${lignes% *}
    PG_PORT=${lignes#* }
}

# Commandes d'administration, par le compte système postgres.
pg() { runuser -u postgres -- psql -X -q -A -t -v ON_ERROR_STOP=1 -p "$PG_PORT" "$@" </dev/null; }
base_existe() { [ "$(pg -c "SELECT count(*) FROM pg_database WHERE datname = '$1'")" = 1 ]; }
base_a_nous() { [ "$(pg -c "SELECT coalesce(shobj_description(oid, 'pg_database'), '') FROM pg_database WHERE datname = '$1'")" = "$MARQUE" ]; }

# Une base vide, qu'aucun autre compte ne peut ouvrir.
creer_base() {
    pg -c "CREATE DATABASE $1 OWNER $MIGRATION TEMPLATE template0 ENCODING 'UTF8' LOCALE_PROVIDER icu ICU_LOCALE 'fr' LOCALE 'C.UTF-8'" 2>"$TRAVAIL/pg" || { cat "$TRAVAIL/pg" >&2; false; }
    pg -c "COMMENT ON DATABASE $1 IS '$MARQUE'" -c "REVOKE ALL ON DATABASE $1 FROM PUBLIC"
}

# Une copie exacte de la base en service, pour la mettre à niveau. L'application doit être en pause.
copier_base() {
    pg -c "CREATE DATABASE $1 TEMPLATE $APP OWNER $MIGRATION"
    pg -c "COMMENT ON DATABASE $1 IS '$MARQUE'" -c "REVOKE ALL ON DATABASE $1 FROM PUBLIC"
}

# Écrit à côté, avec les mêmes droits, puis renomme.
remplacer_hba() {
    cp -p "$2" "$2.servercockpit"
    cat "$1" >"$2.servercockpit"
    mv -f "$2.servercockpit" "$2"
}

# L'application lit et écrit les lignes, sans pouvoir changer la structure. À refaire après chaque migration.
donner_droits() {
    pg -c "GRANT CONNECT ON DATABASE $1 TO $APP"
    pg -d "$1" -c 'REVOKE ALL ON SCHEMA public FROM PUBLIC' -c "GRANT USAGE ON SCHEMA public TO $APP" \
        -c "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO $APP" \
        -c "GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO $APP" \
        -c "REVOKE INSERT, UPDATE, DELETE ON doctrine_migration_versions FROM $APP"
}

# Sauvegarde en clair sur la sortie, par le compte des migrations.
extraire_base() { runuser -u "$MIGRATION" -- pg_dump -Fc --no-owner --no-acl -h /run/postgresql -p "$PG_PORT" "$1"; }

# Remplit une base à part depuis l'entrée. Elle est recréée à chaque fois.
restaurer_a_part() {
    if base_existe "$1"; then
        base_a_nous "$1" || erreur "la base $1 existe et n'a pas été créée par ces scripts."
        pg -c "DROP DATABASE $1"
    fi
    creer_base "$1"
    runuser -u "$MIGRATION" -- pg_restore --no-owner --no-acl --exit-on-error --single-transaction -h /run/postgresql -p "$PG_PORT" -d "$1"
}

# Met une base préparée à la place de la base en service. L'ancienne est gardée, sous un autre nom.
remplacer_base() {
    # Les deux d'un coup : une coupure ne laisse jamais le serveur sans base.
    pg -1 -c "ALTER DATABASE $APP RENAME TO $2" -c "ALTER DATABASE $1 RENAME TO $APP"
    donner_droits "$APP"
}

# --- Sauvegardes ------------------------------------------------------------------------------------------------

# Avant un changement. Seule la copie locale est indispensable : un envoi raté (code 3) est dit, sans rien bloquer.
sauvegarder_avant() {
    local code=0
    bash "$1/sauvegarder.sh" --avant || code=$?
    case "$code" in
        0) ;;
        3) dire '  La copie sur ce serveur est faite : la suite continue. L'"'"'envoi sera repris à la prochaine sauvegarde.' ;;
        *) erreur 'la sauvegarde a échoué : rien n'"'"'est changé sans elle.' ;;
    esac
}

# L'espace d'OVH s'appelle « copies: » dans rclone.conf. Les clés sont lues dans ce fichier : jamais dans une commande.
DISTANT=copies:
RCLONE_FICHIER=$REGLAGES/rclone.conf
rcl() {
    HOME=$TRAVAIL rclone --config "$RCLONE_FICHIER" --retries 2 --low-level-retries 2 --contimeout 10s --timeout 30s \
        --log-level ERROR --stats 0 "$@" 2>>"$TRAVAIL/rclone"
}

# La raison d'un échec, en français. Le texte de rclone n'est montré que s'il est inconnu et ne contient aucune clé.
raison_rclone() {
    local texte
    texte=$(tail -n 20 "$TRAVAIL/rclone" 2>/dev/null) || true
    if grep -qiE 'QuotaExceeded|InsufficientStorage|status code: 507|no space left|StorageFull' <<<"$texte"; then
        echo 'l'"'"'espace est plein'
    elif grep -qiE 'SignatureDoesNotMatch|InvalidAccessKeyId|AccessDenied|Forbidden|status code: 40[13]' <<<"$texte"; then
        echo 'OVH refuse la clé, ou cette clé n'"'"'a pas le droit d'"'"'utiliser cet espace'
    elif grep -qiE 'NoSuchBucket|directory not found|status code: 404' <<<"$texte"; then
        echo 'l'"'"'espace est introuvable : vérifiez son nom et sa région'
    elif grep -qiE 'dial tcp|lookup|timeout|deadline|connection|unreachable|no such host|EOF|x509|tls|status code: 5' <<<"$texte"; then
        echo 'OVH ne répond pas'
    elif [ -n "$texte" ] && ! grep -qFf <(sed -n 's/^\(access_key_id\|secret_access_key\) = //p' "$RCLONE_FICHIER") <<<"$texte"; then
        echo "réponse inattendue : $(tail -n 1 <<<"$texte" | cut -c 1-200)"
    else
        echo 'réponse inattendue'
    fi
}

# --- Application ------------------------------------------------------------------------------------------------

# console COMPTE VERSION BASE arguments... : aucune variable de root n'est transmise.
console() {
    local compte=$1 version=$2 base=$3
    shift 3
    runuser -u "$compte" -- env -i PATH=/usr/bin:/bin HOME=/nonexistent LC_ALL=C.UTF-8 APP_ENV=prod APP_DEBUG=0 \
        "DATABASE_URL=postgresql://$compte@localhost/$base?host=/run/postgresql&port=$PG_PORT&serverVersion=17&charset=utf8" \
        php8.4 "$version/bin/console" --no-interaction "$@" </dev/null
}

# La même, sans ses messages techniques. Ils sont montrés si elle échoue.
console_muette() { console "$@" >"$TRAVAIL/console" 2>&1 || { tail -n 20 "$TRAVAIL/console" >&2; false; }; }

MINUTEURS=(servercockpit-status servercockpit-sites servercockpit-purge servercockpit-sauvegarde servercockpit-certificat)
TRAVAUX=(servercockpit-sites.service servercockpit-purge.service servercockpit-sauvegarde.service)

# Arrête ServerCockpit seul : ses minuteurs, ses commandes et ses pages.
pause_application() {
    local u
    for u in servercockpit-sites servercockpit-purge servercockpit-sauvegarde; do
        if systemctl is-active -q "$u.timer"; then systemctl stop "$u.timer"; fi
    done
    # Laisse finir un contrôle en cours, puis arrête.
    systemctl stop "${TRAVAUX[@]}" servercockpit-web.service 2>/dev/null || true
}

reprise_application() {
    local u
    # systemd refuse un service démarré plus de cinq fois en dix secondes : des relances rapprochées n'y changent rien.
    for u in servercockpit-web.service servercockpit-status.service servercockpit-sites.timer servercockpit-purge.timer servercockpit-sauvegarde.timer; do
        systemctl reset-failed "$u" 2>/dev/null || true
    done
    systemctl start servercockpit-web.service
    for u in servercockpit-sites servercockpit-purge servercockpit-sauvegarde; do
        if systemctl is-enabled -q "$u.timer" 2>/dev/null; then systemctl start "$u.timer"; fi
    done
}

# Ce que ces scripts ne peuvent pas faire seuls.
resumer_reste() {
    local dns
    dns=$(getent ahostsv4 "$DOMAINE" | awk 'NR == 1 { print $1 }') || true
    [ "$dns" = "$VPN_ADRESSE" ] || dire "  À FAIRE chez OVH : une entrée A pour $DOMAINE, vers $VPN_ADRESSE. Aujourd'hui : ${dns:-aucune}."
    grep -qs '^[^#]' "$REGLAGES/vpn-appareils" || dire "  À FAIRE : ajouter votre appareil au VPN avec sudo $OUTILS/installer-vpn.sh ajouter-appareil NOM CLE"
    [ "$(pg -d "$APP" -c 'SELECT count(*) FROM "user"')" != 0 ] || dire "  À FAIRE : créer votre compte avec sudo $OUTILS/installer.sh --administrateur"
    rappeler_reglages
}

# Une vraie visite, par nginx, HTTPS et le VPN, puis la base avec les droits de l'application.
sante() {
    local page fichier code=0
    page=$(curl -fsS --max-time 15 --noproxy '*' --resolve "$DOMAINE:443:$VPN_ADRESSE" "https://$DOMAINE/login" 2>"$TRAVAIL/sante") || { dire "  santé : la page de connexion ne répond pas ($(tail -n 1 "$TRAVAIL/sante"))"; return 1; }
    grep -q 'ServerCockpit' <<<"$page" && grep -q '_csrf_token' <<<"$page" || { dire '  santé : la page de connexion est incomplète'; return 1; }
    fichier=$(grep -oE '/build/[A-Za-z0-9._-]+\.css' <<<"$page" | head -n 1) || true
    [ -n "$fichier" ] || { dire '  santé : aucun style dans la page'; return 1; }
    curl -fsS -o /dev/null -D "$TRAVAIL/entetes" --max-time 15 --noproxy '*' --resolve "$DOMAINE:443:$VPN_ADRESSE" "https://$DOMAINE$fichier" 2>/dev/null || { dire '  santé : les styles ne répondent pas'; return 1; }
    grep -qi '^content-security-policy:' "$TRAVAIL/entetes" || { dire '  santé : protections absentes sur les styles'; return 1; }
    console "$APP" "$CODE/current" "$APP" doctrine:migrations:up-to-date >"$TRAVAIL/sante" 2>&1 || code=$?
    [ "$code" = 0 ] || { dire '  santé : la base n'"'"'est pas à jour, ou l'"'"'application ne peut pas la lire'; return 1; }
    dire '  santé : page de connexion, styles et base corrects'
}
