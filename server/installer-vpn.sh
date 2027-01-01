#!/bin/bash
# Géré par ServerCockpit. Installe WireGuard pour ServerCockpit, et ajoute ou retire un appareil.
#
#   installer-vpn.sh --verifier                     dit ce qui serait fait, sans rien changer
#   installer-vpn.sh                                installe ou remet en place
#   installer-vpn.sh ajouter-appareil NOM CLE       CLE : la clé PUBLIQUE de l'appareil
#   installer-vpn.sh retirer-appareil NOM
#
# Ne touche ni à SSH, ni à la route par défaut, ni aux autres règles ufw. Ne relaie rien vers Internet.
# shellcheck source=commun.sh disable=SC2153
. "$(dirname "$0")/commun.sh"

ACTION=installer
if [ "${1:-}" = --verifier ]; then VERIFIER=1; shift; fi
if [ "$#" -gt 0 ]; then ACTION=$1; shift; fi
APPAREILS=$REGLAGES/vpn-appareils
CONF=/etc/wireguard/$INTERFACE.conf
CLE=/etc/wireguard/$INTERFACE.cle
RELAIS=/etc/wireguard/$INTERFACE.nft

# Une adresse IPv4 en nombre entier.
nombre() {
    local a b c d
    IFS=. read -r a b c d <<<"$1"
    echo $(((10#$a << 24) + (10#$b << 16) + (10#$c << 8) + 10#$d))
}

se_croisent() { # deux réseaux ADRESSE/TAILLE
    local taille=${1#*/} masque
    [ "${2#*/}" -ge "$taille" ] || taille=${2#*/}
    masque=$((taille == 0 ? 0 : (0xFFFFFFFF << (32 - taille)) & 0xFFFFFFFF))
    [ $(($(nombre "${1%/*}") & masque)) = $(($(nombre "${2%/*}") & masque)) ]
}

# Tous les réseaux déjà utilisés ou écrits dans un réglage : adresses, routes, Incus (même arrêté), autres VPN.
reseaux_utilises() {
    local adresse='([0-9]{1,3}\.){3}[0-9]{1,3}(/[0-9]{1,2})?' reseau projet
    {
        ip -4 -o address show | grep -v " $INTERFACE " | grep -oE "inet $adresse" | cut -d' ' -f2
        ip -4 route show table all | grep -vE "^(default|broadcast|local)|dev $INTERFACE " | grep -oE "^(unreachable |blackhole |throw )?$adresse" | grep -oE "$adresse" || true
        if command -v incus >/dev/null; then
            timeout 10 incus project list -f csv -c n </dev/null | sed 's/ (current)$//' | while read -r projet; do
                timeout 10 incus network list --project "$projet" -f csv -c nm </dev/null | sed -n 's/,YES$//p' | while read -r reseau; do
                    timeout 10 incus network get --project "$projet" "$reseau" ipv4.address </dev/null
                    timeout 10 incus network get --project "$projet" "$reseau" ipv4.routes </dev/null
                done
            done | grep -oE "$adresse" || true
        fi
        find /etc/wireguard /etc/openvpn /etc/network /etc/netplan /etc/systemd/network -type f ! -name "$INTERFACE.*" -exec grep -hoE "$adresse" {} + 2>/dev/null || true
    } | sed -E '/\//! s/$/\/32/' | sort -u
}

reseau_libre() { # vrai si ce réseau ne croise aucun réseau de la liste
    local autre
    while read -r autre; do
        # Une adresse seule « 0.0.0.0/0 » est une route par défaut d'un autre VPN, pas un réseau occupé.
        [ "${autre#*/}" -ge 1 ] || continue
        if se_croisent "$1" "$autre"; then return 1; fi
    done <<<"$UTILISES"
}

choisir_reseau() {
    local demande n
    demande=$(reglage VPN_RESEAU)
    # Sans la réponse d'Incus, un de ses réseaux pourrait être repris par erreur.
    if command -v incus >/dev/null && ! timeout 10 incus project list -f csv -c n </dev/null >/dev/null 2>&1; then
        erreur 'Incus est installé mais ne répond pas : impossible de savoir quels réseaux il utilise. Rien n'"'"'a été changé. Voir : systemctl status incus, puis relancez.'
    fi
    UTILISES=$(reseaux_utilises)
    if [ -n "$demande" ]; then
        [[ $demande =~ ^(10|172|192)\.[0-9]{1,3}\.[0-9]{1,3}\.0/24$ ]] || erreur 'VPN_RESEAU doit ressembler à 10.66.77.0/24.'
        reseau_libre "$demande" || erreur "le réseau $demande est déjà utilisé sur ce serveur."
        VPN_RESEAU=$demande
        return
    fi
    for n in $(seq 77 250); do
        if reseau_libre "10.66.$n.0/24"; then
            VPN_RESEAU=10.66.$n.0/24
            return
        fi
    done
    erreur 'aucun réseau libre trouvé. Choisissez VPN_RESEAU dans installation.conf.'
}

ecrire_reglages() {
    {
        echo "# $MARQUE. Refait par installer-vpn.sh : ne pas modifier à la main."
        echo '[Interface]'
        echo "Address = $VPN_ADRESSE/24"
        echo "ListenPort = $VPN_PORT"
        echo '# La clé privée reste dans son propre fichier.'
        echo "PostUp = wg set %i private-key $CLE"
        echo '# Rien ne traverse le serveur : ni vers Internet, ni vers Incus, ni d'"'"'un appareil à l'"'"'autre.'
        echo "PostUp = nft -f $RELAIS"
        echo "PostDown = nft delete table inet $INTERFACE"
        if [ -f "$APPAREILS" ]; then
            # sed, et non grep : sans aucun appareil, grep dirait « échec » et arrêterait tout.
            sed '/^#/d' "$APPAREILS" | while read -r nom cle adresse; do
                printf '\n# %s\n[Peer]\nPublicKey = %s\nAllowedIPs = %s/32\n' "$nom" "$cle" "$adresse"
            done
        fi
    } | poser "$CONF" 600 root:root
}

# Applique la liste des appareils sans couper ceux qui sont connectés.
appliquer() {
    { wg-quick strip "$INTERFACE"; } >"$TRAVAIL/wg"
    wg syncconf "$INTERFACE" "$TRAVAIL/wg"
    # syncconf retire la clé quand elle n'est pas dans le fichier : on la remet.
    wg set "$INTERFACE" private-key "$CLE"
}

installer() {
    local ufw_actif=0
    titre 'Contrôles'
    for commande in ip ss ufw; do command -v $commande >/dev/null || erreur "$commande manque."; done
    verifier_fichiers "$CONF" "$RELAIS" "$REGLAGES/vpn.conf"
    if [ -f "$REGLAGES/vpn.conf" ]; then
        lire_vpn
        dire "  réseau gardé : $VPN_RESEAU, port $VPN_PORT"
        [ "$(reglage VPN_PORT)" = "$VPN_PORT" ] || erreur 'VPN_PORT a changé depuis l'"'"'installation. Vos appareils ne pourraient plus se connecter.'
    else
        VPN_PORT=$(reglage VPN_PORT)
        [[ $VPN_PORT =~ ^[0-9]{4,5}$ ]] && [ "$VPN_PORT" -le 65535 ] || erreur 'VPN_PORT est mal écrit dans installation.conf.'
        [ -z "$(ss -Hlun "sport = :$VPN_PORT")" ] || erreur "le port UDP $VPN_PORT est déjà utilisé."
        ! ip link show "$INTERFACE" >/dev/null 2>&1 || erreur "une interface $INTERFACE existe déjà."
        choisir_reseau
        dire "  réseau libre : $VPN_RESEAU. Réseaux déjà utilisés :" && sed 's/^/    /' <<<"$UTILISES"
    fi
    VPN_ADRESSE=${VPN_RESEAU%.0/24}.1
    if grep -q '^Status: active' <<<"$(LC_ALL=C ufw status)"; then ufw_actif=1; else dire '  ufw n'"'"'est pas actif : il n'"'"'est pas activé par ce script.'; fi

    titre 'WireGuard'
    installer_paquets wireguard-tools nftables
    dossier "$REGLAGES" 755 root:root
    dossier /etc/wireguard 700 root:root
    if [ -s "$CLE" ]; then
        deja 'clé du serveur'
    else
        agir 'clé du serveur, créée ici et jamais affichée' creer_cle
    fi
    poser "$REGLAGES/vpn.conf" 644 root:root <<F
# $MARQUE. Écrit par installer-vpn.sh, lu par les autres scripts.
VPN_RESEAU=$VPN_RESEAU
VPN_ADRESSE=$VPN_ADRESSE
VPN_PORT=$VPN_PORT
F
    poser "$RELAIS" 600 root:root <<F
# $MARQUE. Une table à part : les règles de ufw et d'Incus ne changent pas.
table inet $INTERFACE {
    chain relais {
        type filter hook forward priority -10; policy accept;
        iifname "$INTERFACE" drop
        oifname "$INTERFACE" drop
    }
}
F
    CHANGE=0
    ecrire_reglages
    if systemctl is-active -q "wg-quick@$INTERFACE"; then
        deja 'VPN en marche'
        [ "$CHANGE" = 0 ] || agir 'appliquer la liste des appareils' appliquer
    else
        agir 'démarrer le VPN, maintenant et à chaque démarrage' systemctl enable -q --now "wg-quick@$INTERFACE"
    fi

    titre 'Pare-feu'
    if grep -qE "^ufw allow $VPN_PORT/udp" <<<"$(LC_ALL=C ufw show added)"; then
        deja "port UDP $VPN_PORT ouvert"
    else
        agir "ouvrir le port UDP $VPN_PORT, et rien d'autre" ouvrir "$VPN_PORT/udp" comment 'ServerCockpit, VPN'
    fi
    if grep -qF "ufw allow in on $INTERFACE to $VPN_ADRESSE port 443 proto tcp" <<<"$(LC_ALL=C ufw show added)"; then
        deja 'ServerCockpit joignable par le VPN'
    else
        agir 'laisser le VPN joindre ServerCockpit, sur le port 443 seulement' ouvrir in on "$INTERFACE" to "$VPN_ADRESSE" port 443 proto tcp comment 'ServerCockpit, pages'
    fi
    [ "$ufw_actif" = 1 ] || dire '  la règle servira quand ufw sera activé.'

    [ "$VERIFIER" = 0 ] || return 0
    titre 'Résultat'
    grep -qF "$VPN_ADRESSE/24" <<<"$(ip -4 -o address show "$INTERFACE")" || erreur 'l'"'"'adresse du VPN est absente.'
    dire "  Le VPN est en marche. Adresse du serveur dans le VPN : $VPN_ADRESSE"
    dire "  Clé publique du serveur : $(wg show "$INTERFACE" public-key)"
}

ouvrir() { ufw allow "$@" >/dev/null; }

creer_cle() { (umask 077 && wg genkey >"$CLE.nouveau" && mv "$CLE.nouveau" "$CLE"); }

lire_appareil() {
    NOM=${1:-}
    [[ $NOM =~ ^[a-z0-9][a-z0-9-]{0,30}$ ]] || erreur 'le nom de l'"'"'appareil s'"'"'écrit en minuscules, chiffres et tirets.'
    lire_vpn
    [ -f "$CONF" ] || erreur 'le VPN n'"'"'est pas installé.'
}

ajouter() {
    local cle=${2:-} n adresse='' publique
    lire_appareil "$@"
    [[ $cle =~ ^[A-Za-z0-9+/]{42}[AEIMQUYcgkosw048]=$ ]] || erreur 'cette clé publique n'"'"'a pas la bonne forme (44 caractères, avec « = » à la fin).'
    [ "$cle" != "$(wg show "$INTERFACE" public-key)" ] || erreur 'c'"'"'est la clé du serveur, pas celle de l'"'"'appareil.'
    ! grep -qs "^$NOM " "$APPAREILS" || erreur "l'appareil « $NOM » existe déjà. Retirez-le d'abord."
    ! grep -qsF " $cle " "$APPAREILS" || erreur 'cette clé est déjà utilisée par un autre appareil.'
    for n in $(seq 2 254); do
        adresse=${VPN_RESEAU%.0/24}.$n
        grep -qs " $adresse\$" "$APPAREILS" || break
        adresse=''
    done
    [ -n "$adresse" ] || erreur 'le réseau du VPN est plein.'
    agir "ajouter « $NOM », à l'adresse $adresse" noter_appareil "$NOM" "$cle" "$adresse"
    [ "$VERIFIER" = 0 ] || return 0
    ecrire_reglages
    appliquer
    publique=$(reglage ADRESSE_PUBLIQUE)
    titre "Réglages à écrire sur l'appareil « $NOM »"
    cat <<F
[Interface]
# PrivateKey : gardez celle déjà créée sur l'appareil. Ne l'envoyez nulle part.
Address = $adresse/32

[Peer]
PublicKey = $(wg show "$INTERFACE" public-key)
Endpoint = ${publique:-ADRESSE-PUBLIQUE-DU-SERVEUR}:$VPN_PORT
AllowedIPs = $VPN_ADRESSE/32
PersistentKeepalive = 25
F
}

noter_appareil() {
    { if [ -f "$APPAREILS" ]; then cat "$APPAREILS"; else echo "# $MARQUE. Un appareil par ligne : nom, clé publique, adresse."; fi; echo "$1 $2 $3"; } >"$TRAVAIL/appareils"
    poser "$APPAREILS" 600 root:root <"$TRAVAIL/appareils"
}

oublier_appareil() {
    grep -v "^$1 " "$APPAREILS" >"$TRAVAIL/appareils"
    poser "$APPAREILS" 600 root:root <"$TRAVAIL/appareils"
}

retirer() {
    lire_appareil "$@"
    grep -qs "^$NOM " "$APPAREILS" || erreur "aucun appareil « $NOM »."
    agir "retirer « $NOM » : il ne peut plus se connecter" oublier_appareil "$NOM"
    [ "$VERIFIER" = 0 ] || return 0
    ecrire_reglages
    appliquer
}

preparer_script
case "$ACTION" in
    installer) installer ;;
    ajouter-appareil) ajouter "$@" ;;
    retirer-appareil) retirer "$@" ;;
    *) erreur "action inconnue : $ACTION. Voir l'en-tête de ce script." ;;
esac
