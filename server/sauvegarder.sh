#!/bin/bash
# Géré par ServerCockpit. Sauvegarde chiffrée de la base, sur ce serveur puis chez OVH. Lancée chaque nuit par un minuteur.
#
#   sauvegarder.sh --verifier    dit ce qui serait fait, sans rien changer
#   sauvegarder.sh               sauvegarde demandée à la main : les 5 plus récentes sont gardées
#   sauvegarder.sh --nuit        sauvegarde de la nuit : les 14 plus récentes sont gardées
#   sauvegarder.sh --avant       avant une mise à jour, un retour ou un retrait : les 5 plus récentes sont gardées
#
# Chaque sorte est comptée à part. Chez OVH, toutes sont gardées 30 jours.
# Chiffrée avec la clé publique « age ». La clé privée n'est jamais sur ce serveur : ni lui ni OVH ne peuvent lire ces copies.
# Code 1 : aucune copie n'est faite. Code 3 : la copie sur ce serveur est bonne, l'envoi a échoué.
# shellcheck source=commun.sh
. "$(dirname "$0")/commun.sh"

SORTE=main
GARDER=5
JOURS_DISTANTS=30
case "${1:-}" in
    '') ;;
    --verifier) VERIFIER=1 ;;
    # Un renouvellement du certificat peut être en cours à la même heure.
    --nuit) SORTE=nuit; GARDER=14; ATTENTE=900 ;;
    --avant) SORTE=avant ;;
    *) erreur "option inconnue : $1." ;;
esac
preparer_script
lire_postgres
CLE=$(reglage CLE_SAUVEGARDE)
[[ $CLE =~ ^age1[a-z0-9]{58}$ ]] || erreur 'CLE_SAUVEGARDE est vide ou mal écrite dans installation.conf.'
base_a_nous "$APP" || erreur "la base $APP n'existe pas encore."

chiffrer() {
    local fichier
    fichier=$COPIES/base-$(date +%Y%m%d-%H%M%S)-$SORTE.dump.age
    [ ! -e "$fichier" ] || erreur "$fichier existe déjà."
    # Jamais en clair sur le disque. Le nom final n'apparaît que si tout a réussi.
    (umask 077 && extraire_base "$APP" | age -r "$CLE" >"$fichier.partiel")
    [ "$(head -c 21 "$fichier.partiel")" = age-encryption.org/v1 ] && [ "$(stat -c %s "$fichier.partiel")" -gt 1000 ] || erreur 'la copie est vide ou abîmée.'
    mv "$fichier.partiel" "$fichier"
    sync "$fichier"
    dire "  $fichier, $(stat -c %s "$fichier") octets"
}

trier() {
    find "$COPIES" -maxdepth 1 -type f -name "base-*-$SORTE.dump.age" | sort -r | tail -n "+$((GARDER + 1))" | while read -r ancienne; do
        rm -f -- "$ancienne"
        dire "  ancienne copie effacée : $(basename "$ancienne")"
    done
}

echec_envoi() {
    printf 'ÉCHEC DE L'"'"'ENVOI chez OVH : %s. La copie sur ce serveur est bonne.\n' "$1" >&2
    exit 3
}

# Envoie aussi les copies des jours où OVH ne répondait pas. Chaque copie envoyée est relue en entier.
envoyer() {
    local fichier nom relue
    rcl lsf --files-only --format sp --separator ' ' "$DISTANT" >"$TRAVAIL/distant" || echec_envoi "$(raison_rclone)"
    find "$COPIES" -maxdepth 1 -type f -name 'base-*.dump.age' -mtime "-$JOURS_DISTANTS" | sort >"$TRAVAIL/locales"
    while read -r fichier; do
        nom=$(basename "$fichier")
        if grep -qxF "$(stat -c %s "$fichier") $nom" "$TRAVAIL/distant"; then continue; fi
        rcl copyto "$fichier" "$DISTANT$nom" || echec_envoi "$(raison_rclone)"
        relue=$(rcl cat "$DISTANT$nom" | sha256sum) || echec_envoi "$(raison_rclone)"
        if [ "$relue" != "$(sha256sum <"$fichier")" ]; then
            # Effacée, pour être envoyée de nouveau la prochaine fois.
            rcl deletefile "$DISTANT$nom" || true
            echec_envoi "la copie $nom est incomplète à l'arrivée"
        fi
        dire "  $nom : envoyée, puis relue en entier"
    done <"$TRAVAIL/locales"
    # Seulement après un envoi réussi : une panne ne vide jamais l'espace.
    rcl delete --min-age "${JOURS_DISTANTS}d" --include 'base-*.dump.age' "$DISTANT" || echec_envoi "les copies de plus de $JOURS_DISTANTS jours n'ont pas été effacées ($(raison_rclone))"
}

titre 'Sauvegarde'
dossier "$COPIES" 700 root:root
# Un reste d'une sauvegarde coupée.
[ "$VERIFIER" = 1 ] || find "$COPIES" -maxdepth 1 -type f -name 'base-*.partiel' -delete
agir 'copie chiffrée de la base' chiffrer
agir "garder les $GARDER copies les plus récentes de cette sorte" trier
if [ -f "$RCLONE_FICHIER" ]; then
    agir "copies chez OVH, gardées $JOURS_DISTANTS jours" envoyer
elif [ -n "${SERVERCOCKPIT_GUIDE:-}" ]; then
    dire '  copie chez OVH : pas encore réglée'
fi
