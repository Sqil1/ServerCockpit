#!/bin/bash
# Géré par ServerCockpit. Retire ServerCockpit du serveur, sans toucher aux autres applications.
#
#   desinstaller.sh --verifier    dit ce qui serait fait, sans rien changer
#   desinstaller.sh               retire le programme, ses tâches, son site nginx et son VPN
#
# Gardés : la base, les sauvegardes et les réglages. Une nouvelle installation les retrouve.
# Les paquets Debian restent aussi : une autre application s'en sert peut-être.
# shellcheck source=commun.sh disable=SC2153
. "$(dirname "$0")/commun.sh"

case "${1:-}" in
    '') ;;
    --verifier) VERIFIER=1 ;;
    *) erreur "option inconnue : $1." ;;
esac
LIEN_NGINX=/etc/nginx/sites-enabled/servercockpit.conf
SYSCTL=/etc/sysctl.d/60-servercockpit.conf

# Une connexion SSH qui passe par le VPN serait coupée avec lui.
verifier_ssh() {
    if [ ! -f "$REGLAGES/vpn.conf" ]; then return 0; fi
    lire_vpn
    ss -Htnp state established "src $VPN_ADRESSE" >"$TRAVAIL/connexions"
    ! grep -q sshd "$TRAVAIL/connexions" || erreur 'une connexion SSH passe par le VPN, peut-être la vôtre : elle serait coupée. Connectez-vous par l'"'"'adresse publique du serveur, puis relancez.'
}

retirer_site() {
    if [ ! -L "$LIEN_NGINX" ]; then deja 'site absent de nginx'; return 0; fi
    [ "$(readlink "$LIEN_NGINX")" = "$REGLAGES/nginx.conf" ] || erreur "$LIEN_NGINX n'a pas été créé par ces scripts."
    agir 'site retiré de nginx, rechargé sans redémarrage' debrancher
}
debrancher() {
    rm -f "$LIEN_NGINX"
    nginx -t 2>"$TRAVAIL/nginx" || { cat "$TRAVAIL/nginx" >&2; erreur 'nginx refuse sa configuration. Il n'"'"'est pas rechargé et continue comme avant.'; }
    systemctl reload nginx
}

retirer_services() {
    local fichier noms=()
    for fichier in /etc/systemd/system/servercockpit*; do
        if a_nous "$fichier"; then noms+=("$(basename "$fichier")"); fi
    done
    if [ "${#noms[@]}" = 0 ]; then deja 'tâches et pages retirées'; return 0; fi
    agir "${#noms[@]} services et minuteurs arrêtés et retirés" effacer_services "${noms[@]}"
}
effacer_services() {
    local nom
    # Les minuteurs d'abord, pour que rien ne reparte.
    for nom in "$@"; do if [[ $nom = *.timer ]]; then systemctl disable -q --now "$nom"; fi; done
    systemctl disable -q --now servercockpit-web.service
    for nom in "$@"; do if [[ $nom = *.service ]]; then systemctl stop "${nom/@./@*.}"; fi; done
    for nom in "$@"; do rm -f "/etc/systemd/system/$nom"; done
    # La date du dernier passage de chaque minuteur, gardée par systemd.
    rm -f /var/lib/systemd/timers/stamp-servercockpit-*.timer
    systemctl daemon-reload
}

retirer_commandes() {
    local nom
    for nom in mise-a-jour retour reglages; do
        if a_nous "/usr/local/sbin/servercockpit-$nom"; then rm -f "/usr/local/sbin/servercockpit-$nom"; fi
    done
}

retirer_vpn() {
    if [ ! -f "/etc/wireguard/$INTERFACE.conf" ] || [ ! -f "$REGLAGES/vpn.conf" ]; then deja 'VPN absent'; return 0; fi
    a_nous "/etc/wireguard/$INTERFACE.conf" || erreur "/etc/wireguard/$INTERFACE.conf n'a pas été créé par ces scripts."
    agir 'VPN arrêté, règles du pare-feu retirées. Ses clés restent pour une nouvelle installation' arreter_vpn
}
arreter_vpn() {
    systemctl disable -q --now "wg-quick@$INTERFACE"
    # Seulement nos règles. Aucune autre, SSH compris, n'est changée.
    ufw delete allow "$VPN_PORT/udp" >/dev/null
    ufw delete allow in on "$INTERFACE" to "$VPN_ADRESSE" port 443 proto tcp >/dev/null
    rm -f "/etc/wireguard/$INTERFACE.conf" "/etc/wireguard/$INTERFACE.nft"
}

retirer_acces_base() {
    local fichier
    fichier=$(pg -c 'SHOW hba_file')
    if ! grep -q "^# $MARQUE, début" "$fichier"; then deja 'accès à PostgreSQL retirés'; return 0; fi
    sed "/^# $MARQUE, début/,/^# $MARQUE, fin/d" "$fichier" >"$TRAVAIL/hba"
    agir 'accès à PostgreSQL retirés' fermer_base "$fichier"
}
fermer_base() {
    local role
    # Sans nos lignes, nos comptes retrouveraient les accès ordinaires : ils perdent d'abord le droit de se connecter.
    for role in "$APP" "$MIGRATION"; do
        [ "$(pg -c "SELECT count(*) FROM pg_roles WHERE rolname = '$role'")" = 0 ] || pg -c "ALTER ROLE $role NOLOGIN"
    done
    remplacer_hba "$TRAVAIL/hba" "$1"
    pg -c 'SELECT pg_reload_conf()' >/dev/null
}

retirer_fichiers() {
    rm -rf /opt/servercockpit/versions /var/lib/servercockpit-racine /var/lib/servercockpit-app /var/lib/servercockpit
    rm -f /opt/servercockpit/current "$ETAT/precedente" "$ETAT/en-cours" "$ETAT/guidee"
    retirer_commandes
    rmdir /opt/servercockpit 2>/dev/null || true
    rm -f /etc/servercockpit/nginx.conf /etc/servercockpit/nginx-php.conf /etc/servercockpit/nginx-entetes.conf /etc/servercockpit/php.ini /etc/servercockpit/php-fpm.conf
    if a_nous "$SYSCTL"; then
        rm -f "$SYSCTL"
        # Un autre programme a pu demander le même réglage : il le garde.
        grep -rqs 'ip_nonlocal_bind' /etc/sysctl.conf /etc/sysctl.d /usr/lib/sysctl.d || sysctl -q -w net.ipv4.ip_nonlocal_bind=0
    fi
}

SANS_RAPPEL=1
preparer_script
titre 'Contrôles'
lire_postgres
verifier_ssh
if [ "$VERIFIER" = 0 ]; then
    dire '  ServerCockpit et son VPN vont être retirés. La base, les sauvegardes et les réglages restent.'
    demander_accord 'Continuer ?'
fi
titre 'Retrait'
# Une dernière copie, tant que tout est là.
if [ -L "$CODE/current" ] && base_existe "$APP"; then agir 'dernière sauvegarde' sauvegarder_avant "$(dirname "$0")"; fi
retirer_site
retirer_services
retirer_vpn
retirer_acces_base
agir 'programme retiré' retirer_fichiers
titre 'Résultat'
dire "  Gardés : les bases de ServerCockpit, $COPIES, $REGLAGES et $OUTILS."
dire '  Pour les effacer aussi, voir docs/INSTALLATION.md, « Tout effacer ».'
