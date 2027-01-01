#!/bin/bash
# Géré par ServerCockpit. Certificat Let's Encrypt par le DNS d'OVH, pour ServerCockpit seul.
#
#   certificat.sh --cle-ovh       demande la clé OVH et la range, lisible par root seulement
#   certificat.sh --verifier      dit ce qui serait fait, sans rien changer
#   certificat.sh                 obtient le certificat
#   certificat.sh --renouveler    lancé chaque jour par un minuteur : renouvelle 30 jours avant la fin
#
# Utilise « lego », rangé dans un dossier à part. Les certificats des autres applications ne sont ni lus ni modifiés.
# shellcheck source=commun.sh disable=SC2153
. "$(dirname "$0")/commun.sh"

ACTION=obtenir
case "${1:-}" in
    '') ;;
    --verifier) VERIFIER=1 ;;
    --renouveler) ACTION=renouveler ;;
    --cle-ovh) ACTION=cle ;;
    *) erreur "option inconnue : $1." ;;
esac
DOSSIER=$REGLAGES/certificats
CLE_OVH=$REGLAGES/ovh

demander_cle() {
    local nom valeur
    [ -t 0 ] || [ -n "${SERVERCOCKPIT_ESSAI:-}" ] || erreur 'à lancer dans un terminal : la clé se saisit au clavier.'
    install -d -m 755 "$REGLAGES"
    dossier "$CLE_OVH" 700 root:root
    for nom in OVH_APPLICATION_KEY OVH_APPLICATION_SECRET OVH_CONSUMER_KEY; do
        while :; do
            IFS= read -rsp "  $nom (rien ne s'affiche) : " valeur || erreur 'la saisie a été coupée. Relancez la même commande.'
            echo
            if [[ $valeur =~ ^[A-Za-z0-9]{16,64}$ ]]; then break; fi
            dire '  Ce n'"'"'est pas la bonne forme : 16 à 64 lettres et chiffres.'
        done
        (umask 077 && printf '%s' "$valeur" >"$CLE_OVH/$nom.nouveau" && mv "$CLE_OVH/$nom.nouveau" "$CLE_OVH/$nom")
    done
    dire '  Clé OVH rangée. Elle n'"'"'est lisible que par root.'
}

# Dit quels outils sont déjà là. Aucun n'est appelé ni modifié.
constater() {
    local trouve=()
    if [ -e /snap/bin/certbot ]; then trouve+=('certbot (snap)'); elif command -v certbot >/dev/null; then trouve+=(certbot); fi
    [ ! -d /root/.acme.sh ] && ! command -v acme.sh >/dev/null || trouve+=(acme.sh)
    ! command -v dehydrated >/dev/null || trouve+=(dehydrated)
    ! command -v lego >/dev/null || trouve+=(lego)
    if [ "${#trouve[@]}" = 0 ]; then dire '  outil de certificats présent : aucun'; else dire "  outil de certificats présent : ${trouve[*]}. Il garde ses certificats et ses réglages."; fi
    dire "  ServerCockpit utilise lego, dans $DOSSIER."
}

lancer_lego() {
    local nom variables=()
    for nom in OVH_APPLICATION_KEY OVH_APPLICATION_SECRET OVH_CONSUMER_KEY; do
        [ -s "$CLE_OVH/$nom" ] || erreur "la clé OVH manque. Lancez d'abord : certificat.sh --cle-ovh"
        # lego lit la valeur dans le fichier : elle n'apparaît ni dans la commande, ni dans son environnement.
        variables+=("${nom}_FILE=$CLE_OVH/$nom")
    done
    # lego écrit beaucoup, en anglais : son texte ne sert qu'en cas d'échec.
    env "${variables[@]}" "OVH_ENDPOINT=${ESSAI_OVH:-ovh-eu}" OVH_PROPAGATION_TIMEOUT=300 \
        lego --accept-tos --email "$COURRIEL" --server "${ESSAI_ACME:-https://acme-v02.api.letsencrypt.org/directory}" \
        --path "$DOSSIER" --dns ovh --domains "$DOMAINE" --key-type ec256 ${ESSAI_DNS:+--dns.resolvers "$ESSAI_DNS"} "$@" >"$TRAVAIL/lego" 2>&1 || {
        tail -n 12 "$TRAVAIL/lego" >&2
        erreur 'le certificat n'"'"'a pas été obtenu. Vérifiez la clé OVH, et que ce domaine est bien dans ce compte OVH.'
    }
}

date_fin() { date -d "$(openssl x509 -in "$DOSSIER/certificates/$DOMAINE.crt" -noout -enddate | cut -d= -f2)" +%d/%m/%Y; }

recharger_nginx() {
    if [ ! -e /etc/nginx/sites-enabled/servercockpit.conf ]; then return 0; fi
    # nginx relit lui-même sa configuration avant de l'appliquer. L'essayer ici échouerait : ce service ne voit pas tout le serveur.
    systemctl reload nginx || erreur 'nginx refuse sa configuration : il n'"'"'est pas rechargé et garde l'"'"'ancien certificat.'
    dire '  fait : nginx rechargé, sans redémarrage'
}

preparer_script
if [ "$ACTION" = cle ]; then
    demander_cle
    exit 0
fi
# Réservé à l'essai dans une machine jetable : voir docs/INSTALLATION.md, dernière partie.
if [ -n "${SERVERCOCKPIT_ESSAI:-}" ] || [ -f "$REGLAGES/essai" ]; then
    SERVERCOCKPIT_ESSAI=1
    # shellcheck disable=SC1091
    . "$REGLAGES/essai"
fi
lire_domaine
COURRIEL=$(reglage COURRIEL)
[[ $COURRIEL =~ ^[^[:space:]@]+@[^[:space:]@]+\.[a-z]+$ ]] || erreur 'COURRIEL est vide ou mal écrit dans installation.conf.'
CERTIFICAT=$DOSSIER/certificates/$DOMAINE.crt

if [ "$ACTION" = renouveler ]; then
    avant=$(sha256sum "$CERTIFICAT")
    lancer_lego renew --days 30 --no-random-sleep
    if [ "$avant" = "$(sha256sum "$CERTIFICAT")" ]; then
        dire "  certificat encore bon, jusqu'au $(date_fin)"
    else
        dire "  certificat renouvelé, jusqu'au $(date_fin)"
        recharger_nginx
    fi
    exit 0
fi

titre 'Certificat'
constater
installer_paquets lego
dossier "$REGLAGES" 755 root:root
dossier "$DOSSIER" 700 root:root
if [ -s "$CERTIFICAT" ] && openssl x509 -in "$CERTIFICAT" -noout -checkend 2592000 >/dev/null; then
    deja "certificat de $DOMAINE, bon jusqu'au $(date_fin)"
else
    [ "$VERIFIER" = 1 ] || [ -s "$CLE_OVH/OVH_CONSUMER_KEY" ] || erreur "la clé OVH manque. Lancez d'abord : certificat.sh --cle-ovh"
    agir "obtenir le certificat de $DOMAINE" lancer_lego run
    [ "$VERIFIER" = 1 ] || dire "  bon jusqu'au $(date_fin)"
fi
