#!/bin/bash
# Géré par ServerCockpit. Sauvegarde chiffrée de la base de ServerCockpit. Lancée chaque nuit par un minuteur.
#
#   sauvegarder.sh --verifier    dit ce qui serait fait, sans rien changer
#   sauvegarder.sh               sauvegarde, puis garde les 14 copies les plus récentes
#
# Chiffrée avec la clé publique « age ». La clé privée n'est jamais sur ce serveur : lui-même ne peut pas relire ses copies.
# shellcheck source=commun.sh
. "$(dirname "$0")/commun.sh"

GARDER=14
case "${1:-}" in
    '') ;;
    --verifier) VERIFIER=1 ;;
    *) erreur "option inconnue : $1." ;;
esac
preparer_script
lire_postgres
CLE=$(grep -m1 '^age1' "$REGLAGES/sauvegarde.pub" 2>/dev/null || true)
[[ $CLE =~ ^age1[a-z0-9]{58}$ ]] || erreur "la clé publique des sauvegardes manque dans $REGLAGES/sauvegarde.pub."
base_a_nous "$APP" || erreur "la base $APP n'existe pas encore."

chiffrer() {
    local fichier
    fichier=$COPIES/base-$(date +%Y%m%d-%H%M%S).dump.age
    [ ! -e "$fichier" ] || erreur "$fichier existe déjà."
    # Jamais en clair sur le disque. Le nom final n'apparaît que si tout a réussi.
    (umask 077 && extraire_base "$APP" | age -r "$CLE" >"$fichier.partiel")
    [ "$(head -c 21 "$fichier.partiel")" = age-encryption.org/v1 ] && [ "$(stat -c %s "$fichier.partiel")" -gt 1000 ] || erreur 'la copie est vide ou abîmée.'
    mv "$fichier.partiel" "$fichier"
    sync "$fichier"
    dire "  $fichier, $(stat -c %s "$fichier") octets"
}

trier() {
    find "$COPIES" -maxdepth 1 -type f -name 'base-*.dump.age' | sort -r | tail -n "+$((GARDER + 1))" | while read -r ancienne; do
        rm -f -- "$ancienne"
        dire "  ancienne copie effacée : $(basename "$ancienne")"
    done
}

titre 'Sauvegarde'
dossier "$COPIES" 700 root:root
# Un reste d'une sauvegarde coupée.
[ "$VERIFIER" = 1 ] || find "$COPIES" -maxdepth 1 -type f -name 'base-*.partiel' -delete
agir 'copie chiffrée de la base' chiffrer
agir "garder les $GARDER copies les plus récentes" trier
