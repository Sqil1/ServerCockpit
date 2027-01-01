#!/bin/bash
# Géré par ServerCockpit. Remplit les deux réglages qui peuvent attendre : les copies chez OVH, et le courriel d'alerte.
#
#   servercockpit-reglages             demande ce qui manque
#   servercockpit-reglages ovh         copies chez OVH, à faire ou à refaire
#   servercockpit-reglages courriel    courriel envoyé si une sauvegarde échoue, à faire ou à refaire
#
# Chaque réglage est essayé avant d'être gardé. Les clés se saisissent au clavier, rien ne s'affiche, seul root les lit.
# shellcheck source=commun.sh
. "$(dirname "$0")/commun.sh"

CHOIX=${1:-manque}
[[ $CHOIX =~ ^(manque|ovh|courriel)$ ]] || erreur "option inconnue : $CHOIX. Possibles : ovh, courriel."
ALERTE=$REGLAGES/courriel.env

lire() { # texte, proposition, forme attendue
    while :; do
        IFS= read -rp "  $1${2:+ [$2]} : " REPONSE || erreur 'la saisie a été coupée. Rien n'"'"'est enregistré : relancez la même commande.'
        REPONSE=${REPONSE:-$2}
        [[ $REPONSE =~ $3 ]] && return 0
        dire '  Ce n'"'"'est pas la bonne forme.'
    done
}

lire_secret() { # texte, forme attendue
    while :; do
        IFS= read -rsp "  $1 (rien ne s'affiche) : " REPONSE || erreur 'la saisie a été coupée. Rien n'"'"'est enregistré : relancez la même commande.'
        echo
        [[ $REPONSE =~ $2 ]] && return 0
        dire '  Ce n'"'"'est pas la bonne forme.'
    done
}

regler_ovh() {
    local espace region cle secret essai autre
    titre 'Copies chez OVH'
    dire '  Un espace et une clé pour ServerCockpit seul, jamais ceux d'"'"'une autre application : voir docs/INSTALLATION.md.'
    installer_paquets rclone
    lire 'Nom de l'"'"'espace' servercockpit-sauvegardes '^servercockpit[a-z0-9-]{0,50}$'
    espace=$REPONSE
    lire 'Région de l'"'"'espace, différente de celle du serveur' sbg '^[a-z][a-z0-9-]{1,19}$'
    region=$REPONSE
    lire_secret 'Clé d'"'"'accès' '^[A-Za-z0-9]{16,128}$'
    cle=$REPONSE
    lire_secret 'Clé secrète' '^[A-Za-z0-9/+=]{16,128}$'
    secret=$REPONSE

    RCLONE_FICHIER=$TRAVAIL/rclone.conf
    (umask 077 && cat >"$RCLONE_FICHIER") <<F
# $MARQUE. Écrit par servercockpit-reglages, lu par root seulement.
[ovh]
type = s3
provider = Other
endpoint = https://s3.$region.io.cloud.ovh.net
region = $region
no_check_bucket = true
access_key_id = $cle
secret_access_key = $secret

[copies]
type = alias
remote = ovh:$espace
F
    unset cle secret REPONSE
    dire '  essai : écrire, relire, effacer...'
    essai=essai-$(date +%Y%m%d-%H%M%S)
    openssl rand -hex 32 >"$TRAVAIL/essai"
    rcl copyto "$TRAVAIL/essai" "$DISTANT$essai" || erreur "l'essai a échoué : $(raison_rclone). Rien n'est enregistré."
    rcl cat "$DISTANT$essai" >"$TRAVAIL/essai.relu" || erreur "l'essai a échoué : $(raison_rclone). Rien n'est enregistré."
    cmp -s "$TRAVAIL/essai" "$TRAVAIL/essai.relu" || erreur 'le fichier d'"'"'essai revient abîmé. Rien n'"'"'est enregistré.'
    rcl deletefile "$DISTANT$essai" || erreur "cette clé ne peut pas effacer les vieilles copies : $(raison_rclone). Rien n'est enregistré."
    # OVH peut montrer le nom des autres espaces. La clé ne doit pas pouvoir les ouvrir.
    rcl lsf --dirs-only ovh: >"$TRAVAIL/espaces" || true
    while read -r autre; do
        autre=${autre%/}
        if [ "$autre" = "$espace" ]; then continue; fi
        ! rcl lsf --max-depth 1 "ovh:$autre" >/dev/null || erreur "cette clé ouvre aussi l'espace « $autre ». Limitez-la à « $espace » (docs/INSTALLATION.md). Rien n'est enregistré."
    done <"$TRAVAIL/espaces"
    dire '  la clé marche, et n'"'"'ouvre aucun autre espace'
    install -m 600 -o root -g root "$RCLONE_FICHIER" "$REGLAGES/rclone.conf.nouveau"
    mv -f "$REGLAGES/rclone.conf.nouveau" "$REGLAGES/rclone.conf"
    dire '  fait : réglage gardé. Première sauvegarde envoyée maintenant :'
    bash "$ICI/sauvegarder.sh"
}

# Tout est écrit sous la forme %XX : aucun signe du mot de passe ne peut être mal compris.
encoder() { printf %s "$1" | od -An -v -tx1 | tr -d ' \n' | sed 's/../%&/g'; }

envoyer_essai() {
    systemctl reset-failed 'servercockpit-alerte@essai.service' 2>/dev/null || true
    systemctl start 'servercockpit-alerte@essai.service' 2>/dev/null
}

regler_courriel() {
    local serveur port compte secret expediteur adresse='^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[a-z]+$'
    titre 'Courriel d'"'"'alerte'
    dire '  Le compte d'"'"'envoi est celui de votre fournisseur de courriel. Son mot de passe ne sert qu'"'"'aux alertes.'
    lire 'Serveur d'"'"'envoi (SMTP)' '' '^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])$'
    serveur=$REPONSE
    lire 'Port' 465 '^(465|587)$'
    port=$REPONSE
    lire 'Compte' '' '^[^[:space:]]{1,200}$'
    compte=$REPONSE
    lire_secret 'Mot de passe' '^.{1,200}$'
    secret=$REPONSE
    if [[ $compte =~ $adresse ]]; then expediteur=$compte; else expediteur=''; fi
    lire 'Adresse d'"'"'expédition' "$expediteur" "$adresse"
    expediteur=$REPONSE
    lire 'Adresse qui reçoit les alertes' "$(reglage COURRIEL)" "$adresse"

    [ ! -f "$ALERTE" ] || cp -p "$ALERTE" "$TRAVAIL/courriel.avant"
    # Toujours chiffré : dès la connexion sur 465, obligatoirement avant le mot de passe sur 587.
    (umask 077 && cat >"$ALERTE.nouveau") <<F
# $MARQUE. Écrit par servercockpit-reglages, lu par root seulement.
MAILER_DSN=$(if [ "$port" = 465 ]; then echo smtps; else echo smtp; fi)://$(encoder "$compte"):$(encoder "$secret")@$serveur:$port$(if [ "$port" = 587 ]; then echo '?require_tls=true'; fi)
MAILER_EXPEDITEUR=$expediteur
ALERTES_EMAIL=$REPONSE
F
    unset secret
    mv -f "$ALERTE.nouveau" "$ALERTE"
    dire '  essai : envoi d'"'"'un courriel...'
    if ! envoyer_essai; then
        # Pas de nouvel essai en arrière-plan avec un réglage refusé.
        systemctl stop 'servercockpit-alerte@essai.service' 2>/dev/null || true
        systemctl reset-failed 'servercockpit-alerte@essai.service' 2>/dev/null || true
        if [ -f "$TRAVAIL/courriel.avant" ]; then cp -p "$TRAVAIL/courriel.avant" "$ALERTE"; else rm -f "$ALERTE"; fi
        erreur 'le courriel d'"'"'essai n'"'"'est pas parti. Vérifiez le serveur, le port, le compte et le mot de passe. Le réglage d'"'"'avant est remis. Détails : journalctl -u servercockpit-alerte@essai -n 20'
    fi
    dire "  fait : courriel d'essai envoyé à $REPONSE. Vérifiez qu'il est arrivé, aussi dans les indésirables."
}

SANS_RAPPEL=1
preparer_script
[ -t 0 ] || erreur 'à lancer dans un terminal : les clés se saisissent au clavier.'
[ -L "$CODE/current" ] || erreur 'installez d'"'"'abord ServerCockpit.'
if [ "$CHOIX" = ovh ] || { [ "$CHOIX" = manque ] && [ ! -f "$REGLAGES/rclone.conf" ]; }; then regler_ovh; fi
if [ "$CHOIX" = courriel ] || { [ "$CHOIX" = manque ] && [ ! -f "$ALERTE" ]; }; then regler_courriel; fi
titre 'État des réglages'
[ ! -f "$REGLAGES/rclone.conf" ] || dire '  copies chez OVH : réglées'
[ ! -f "$ALERTE" ] || dire '  courriel d'"'"'alerte : réglé'
rappeler_reglages
