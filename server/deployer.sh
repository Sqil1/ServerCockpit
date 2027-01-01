#!/bin/bash
# Géré par ServerCockpit. Guide la première installation, ou présente une mise à jour et attend votre accord.
# Lancé par ouvrir.sh, depuis l'archive vérifiée. Tous les contrôles et les protections restent dans installer.sh.
# shellcheck source=commun.sh disable=SC2153
. "$(dirname "$0")/commun.sh"

ARCHIVE=${1:-}
DEPOT=/root/servercockpit-installation
GUIDE=$ETAT/guidee
CONF=$REGLAGES/installation.conf
CORRIGER=0

# --- Questions --------------------------------------------------------------------------------------------------

poser_question() { # texte ; la réponse va dans REPONSE
    REPONSE=''
    IFS= read -rp "  $1 : " REPONSE || erreur 'la saisie a été coupée. Vos réponses déjà données sont gardées : relancez la même commande.'
}

noter() { # nom, valeur
    sed "s|^$1=.*|$1=$2|" "$CONF" >"$CONF.nouveau"
    # Un fichier écrit à la main peut ne pas avoir cette ligne.
    grep -q "^$1=" "$CONF.nouveau" || printf '%s=%s\n' "$1" "$2" >>"$CONF.nouveau"
    mv -f "$CONF.nouveau" "$CONF"
}

# Une réponse déjà donnée n'est pas redemandée. Chaque réponse est écrite tout de suite.
demander() { # nom, texte, proposition, forme attendue, exemple
    local nom=$1 valeur propose=$3
    valeur=$(reglage "$nom")
    if [[ $valeur =~ $4 ]] && [[ $valeur != *.example ]]; then
        if [ "$CORRIGER" = 0 ]; then deja "$2 : $valeur"; return 0; fi
        propose=$valeur
    fi
    while :; do
        poser_question "$2${propose:+ [$propose]}"
        valeur=${REPONSE:-$propose}
        if [[ $valeur == AGE-SECRET-KEY-* ]]; then
            dire '  C'"'"'est la clé PRIVÉE : elle ne doit jamais aller sur un serveur. Rien n'"'"'est enregistré. Refaites une paire de clés, puis collez la ligne « age1... ».'
        elif [[ $valeur =~ $4 ]] && [[ $valeur != *.example ]]; then
            break
        else
            dire "  Ce n'est pas la bonne forme. Exemple : $5"
        fi
    done
    noter "$nom" "$valeur"
}

# L'adresse du serveur vers Internet, sans rien demander à personne. Vide si elle est privée.
adresse_publique() {
    local adresse
    adresse=$(ip -4 route get 192.0.2.1 2>/dev/null | sed -n 's/.* src \([0-9.]*\).*/\1/p') || true
    if [[ ! $adresse =~ ^(10\.|127\.|169\.254\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.|100\.(6[4-9]|[7-9][0-9]|1[01][0-9]|12[0-7])\.) ]]; then echo "$adresse"; fi
}

choisir_port() {
    local port
    if [ -f "$REGLAGES/vpn.conf" ]; then return 0; fi
    port=$(reglage VPN_PORT)
    [[ $port =~ ^[0-9]{4,5}$ ]] || port=51820
    while [ -n "$(ss -Hlun "sport = :$port")" ]; do
        [ "$port" -lt 65000 ] || erreur 'aucun port UDP libre pour le VPN.'
        dire "  le port UDP $port est déjà pris : le suivant est essayé"
        port=$((port + 1))
    done
    noter VPN_PORT "$port"
}

cle_ovh_presente() { [ -s "$REGLAGES/ovh/OVH_APPLICATION_KEY" ] && [ -s "$REGLAGES/ovh/OVH_APPLICATION_SECRET" ] && [ -s "$REGLAGES/ovh/OVH_CONSUMER_KEY" ]; }

poser_questions() {
    demander DOMAINE 'Domaine de ServerCockpit' '' '^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$' cockpit.votre-domaine.fr
    demander COURRIEL 'Votre courriel, pour Let'"'"'s Encrypt' '' '^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+\.[a-z]+$' vous@votre-domaine.fr
    demander ADRESSE_PUBLIQUE 'Adresse publique du serveur' "$(adresse_publique)" '^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$' 192.0.2.10
    demander CLE_SAUVEGARDE 'Clé PUBLIQUE des sauvegardes, créée sur votre poste' '' '^age1[a-z0-9]{58}$' 'age1... (62 caractères)'
    choisir_port
    if cle_ovh_presente; then
        if [ "$CORRIGER" = 0 ]; then deja 'clé OVH du domaine'; return 0; fi
        poser_question 'Remplacer la clé OVH du domaine ? oui, ou Entrée pour la garder'
        if [ "$REPONSE" != oui ]; then return 0; fi
    fi
    dire '  Clé OVH du domaine : trois valeurs à coller.'
    bash "$ICI/certificat.sh" --cle-ovh
}

# --- Contrôle sans rien changer ---------------------------------------------------------------------------------

controler() {
    dire '  contrôle en cours, sans rien changer...'
    if ! bash "$ICI/installer.sh" --verifier >"$TRAVAIL/controle" 2>&1; then
        tail -n 15 "$TRAVAIL/controle" >&2
        erreur 'le contrôle a trouvé un problème. Rien n'"'"'est installé. Corrigez, puis relancez la même commande.'
    fi
}

# Ce que le contrôle a trouvé, en quelques lignes. Le texte sur PHP est repris en entier : l'accord porte aussi dessus.
resumer_controle() {
    local php
    sed -n -e 's/^  ferait : installer \(.*\), sans mettre à jour.*/  Paquets Debian ajoutés : \1/p' "$TRAVAIL/controle" | sort -u
    grep -q '^  Paquets\|ferait : installer' "$TRAVAIL/controle" || dire '  Paquets Debian ajoutés : aucun'
    php=$(sed -n '/^== Votre accord est nécessaire/,/^  demanderait/p' "$TRAVAIL/controle" | sed '1d;$d')
    if [ -n "$php" ]; then printf '\n  À LIRE :\n%s\n\n' "$php"; fi
    dire '  nginx, PostgreSQL et php8.4-fpm ne sont pas redémarrés. SSH n'"'"'est pas touché.'
}

lancer_installation() {
    # Le résumé contient déjà l'explication sur PHP, et le « oui » vient d'être donné.
    SERVERCOCKPIT_GUIDE=1 bash "$ICI/installer.sh" || {
        cat >&2 <<F

L'installation s'est arrêtée. La raison est écrite au-dessus. Après correction, relancez la même commande :
  $RELANCE
F
        erreur 'installation non terminée.'
    }
}

ranger() {
    find "$DEPOT" -mindepth 1 -maxdepth 1 -exec rm -rf {} +
    dire "  Vous pouvez effacer $ARCHIVE et son empreinte."
}

# --- Première installation --------------------------------------------------------------------------------------

compter_comptes() { pg -d "$APP" -c 'SELECT count(*) FROM "user"'; }

proposer_administrateur() {
    titre 'Votre compte'
    if [ "$(compter_comptes)" != 0 ]; then deja 'compte administrateur'; return 0; fi
    poser_question 'Créer votre compte administrateur maintenant ? Entrée pour oui, ou non'
    if [[ $REPONSE =~ ^n ]]; then return 0; fi
    bash "$ICI/installer.sh" --administrateur || true
    # Ctrl+C pendant les questions ne donne pas toujours un code d'erreur : seule la base fait foi.
    [ "$(compter_comptes)" != 0 ] || erreur "le compte n'a pas été créé. ServerCockpit est installé. Pour continuer : $RELANCE"
}

proposer_appareil() {
    local nom
    titre 'Votre premier appareil'
    if grep -qs '^[^#]' "$REGLAGES/vpn-appareils"; then deja 'un appareil est dans le VPN'; return 0; fi
    dire '  Sur l'"'"'appareil : application WireGuard, « Ajouter un tunnel », « Créer ». Elle affiche une clé publique.'
    while :; do
        poser_question 'Clé PUBLIQUE de l'"'"'appareil, ou Entrée pour le faire plus tard'
        if [ -z "$REPONSE" ]; then return 0; fi
        [[ $REPONSE =~ ^[A-Za-z0-9+/]{42}[AEIMQUYcgkosw048]=$ ]] && break
        dire '  Ce n'"'"'est pas la bonne forme : 44 caractères, avec « = » à la fin.'
    done
    nom=$REPONSE
    while :; do
        poser_question 'Nom de l'"'"'appareil [telephone]'
        [[ ${REPONSE:-telephone} =~ ^[a-z0-9][a-z0-9-]{0,30}$ ]] && break
        dire '  En minuscules, chiffres et tirets seulement.'
    done
    bash "$ICI/installer-vpn.sh" ajouter-appareil "${REPONSE:-telephone}" "$nom" || erreur "l'appareil n'a pas été ajouté. ServerCockpit est installé. Pour continuer : $RELANCE"
}

version_en_service() { if [ -L "$CODE/current" ]; then basename "$(readlink "$CODE/current")"; fi; }

guider() {
    local d
    [ -t 0 ] || erreur 'à lancer dans un terminal : des questions sont posées. Rien n'"'"'a été changé.'
    titre 'Première installation de ServerCockpit'
    dire '  Vous pouvez arrêter avec Ctrl+C et relancer la même commande : vos réponses sont gardées.'
    install -d -m 755 "$REGLAGES"
    install -d -m 700 "$ETAT"
    touch "$GUIDE"
    [ -f "$CONF" ] || { sed -E 's/^(DOMAINE|COURRIEL|ADRESSE_PUBLIQUE)=.*/\1=/' "$ICI/installation.example.conf" >"$CONF.nouveau" && mv "$CONF.nouveau" "$CONF"; }
    if [ "$(version_en_service)" != "$(cat "$ICI/../VERSION")" ] || [ -f "$ETAT/en-cours" ]; then
        titre 'Questions'
        poser_questions
        while :; do
            titre 'Contrôle'
            controler
            titre 'Résumé'
            for d in DOMAINE COURRIEL ADRESSE_PUBLIQUE CLE_SAUVEGARDE VPN_PORT; do dire "  $d : $(reglage "$d")"; done
            sed -n 's/^  \(réseau \(libre\|gardé\) : [^.]*\.[^ ]*\).*/  VPN : \1/p' "$TRAVAIL/controle" | sed 's/[.,]$//'
            resumer_controle
            poser_question 'Tapez oui pour installer, ou corriger pour changer une réponse'
            case "$REPONSE" in
                oui) break ;;
                corriger) CORRIGER=1; titre 'Questions'; poser_questions; CORRIGER=0 ;;
                *) erreur 'sans votre accord, rien n'"'"'est installé. Vos réponses sont gardées.' ;;
            esac
        done
        lancer_installation
    else
        # Coupée après l'installation : il ne reste que les propositions.
        deja 'ServerCockpit est installé'
    fi
    lire_postgres
    lire_vpn
    lire_domaine
    proposer_administrateur
    proposer_appareil
    titre 'Ce qui reste à faire'
    resumer_reste
    rm -f "$GUIDE"
    ranger
}

# --- Mise à jour ------------------------------------------------------------------------------------------------

mettre_a_jour() {
    local actuelle nouvelle nouvelles
    actuelle=$(version_en_service)
    nouvelle=$(cat "$ICI/../VERSION")
    lire_postgres
    lire_domaine
    lire_vpn
    titre 'Mise à jour de ServerCockpit'
    controler
    pg -d "$APP" -c 'SELECT version FROM doctrine_migration_versions' | sed 's/.*\\//' | sort >"$TRAVAIL/faites"
    nouvelles=$(find "$ICI/../migrations" -name 'Version*.php' -printf '%f\n' | sed 's/\.php$//' | sort | comm -13 "$TRAVAIL/faites" - | wc -l)
    dire "  En service : $actuelle"
    if [ "$actuelle" = "$nouvelle" ]; then
        dire '  Cette version est déjà en service. Continuer vérifie tout et remet en place ce qui manque.'
    else
        dire "  Nouvelle   : $nouvelle"
        dire '  Une sauvegarde est faite avant. Si la nouvelle version répond mal, l'"'"'ancienne est remise toute seule.'
    fi
    if [ "$nouvelles" = 0 ]; then dire '  Base : inchangée.'; else dire "  Base : $nouvelles changement(s), faits sur une copie. Celle d'aujourd'hui est gardée."; fi
    resumer_controle
    rappeler_reglages
    demander_accord 'Installer ?'
    lancer_installation
    titre 'Ce qui reste à faire'
    resumer_reste
    dire '  Pour revenir à la version d'"'"'avant : sudo servercockpit-retour'
    ranger
}

SANS_RAPPEL=1
preparer_script
RELANCE="sudo servercockpit-mise-a-jour $ARCHIVE"
[ -x /usr/local/sbin/servercockpit-mise-a-jour ] || RELANCE="sudo bash ~/servercockpit-premiere-installation.sh $ARCHIVE"
if [ ! -L "$CODE/current" ] || [ -f "$GUIDE" ]; then
    guider
else
    mettre_a_jour
fi
