#!/bin/bash
# Géré par ServerCockpit. Restaure une sauvegarde de ServerCockpit dans une base à part, puis, si vous le demandez, la met en service.
#
#   restaurer.sh --verifier FICHIER      dit ce qui serait fait, sans rien changer
#   restaurer.sh FICHIER                 restaure dans la base « servercockpit_restauration ». Rien ne change pour l'application
#   restaurer.sh --ovh                   montre les copies rangées chez OVH
#   restaurer.sh --ovh NOM               prend cette copie chez OVH, puis la restaure de la même façon
#   restaurer.sh --remplacer             met cette base en service. L'ancienne est gardée à côté
#
# La clé privée se colle au clavier. Elle n'est jamais écrite sur le disque.
# shellcheck source=commun.sh
. "$(dirname "$0")/commun.sh"

A_PART=${APP}_restauration
REMPLACER=0
if [ "${1:-}" = --verifier ]; then VERIFIER=1; shift; fi
if [ "${1:-}" = --remplacer ]; then REMPLACER=1; shift; fi
OVH=0
if [ "${1:-}" = --ovh ]; then OVH=1; shift; fi
FICHIER=${1:-}
NOM=$(basename -- "$FICHIER")
preparer_script
lire_postgres
lire_domaine
lire_vpn

# Apporte la copie dans un fichier provisoire, effacé à la fin.
telecharger() {
    [ -f "$RCLONE_FICHIER" ] || erreur 'les copies chez OVH ne sont pas réglées : sudo servercockpit-reglages ovh'
    if [ -z "$FICHIER" ]; then
        rcl lsf --files-only --include 'base-*.dump.age' --format ps --separator '  ' "$DISTANT" >"$TRAVAIL/liste" || erreur "$(raison_rclone)."
        titre 'Copies chez OVH (nom, taille en octets)'
        sort -r "$TRAVAIL/liste" | sed 's/^/  /'
        [ -s "$TRAVAIL/liste" ] || dire '  aucune'
        dire '  Pour en restaurer une à part : restaurer.sh --ovh NOM'
        exit 0
    fi
    [[ $FICHIER =~ ^base-[0-9]{8}-[0-9]{6}-(nuit|avant|main)\.dump\.age$ ]] || erreur 'ce n'"'"'est pas le nom d'"'"'une copie. Pour les voir : restaurer.sh --ovh'
    if [ "$VERIFIER" = 1 ]; then dire "  ferait : prendre $NOM chez OVH, puis la restaurer dans la base $A_PART"; exit 0; fi
    install -d -m 700 -o root -g root "$COPIES"
    FICHIER=$COPIES/base-venue-d-ovh.partiel
    trap 'rm -f "$COPIES/base-venue-d-ovh.partiel"; rm -rf "$TRAVAIL"' EXIT
    rcl copyto "$DISTANT$NOM" "$FICHIER" || erreur "la copie n'a pas pu être prise : $(raison_rclone)."
    dire "  fait : $NOM prise chez OVH, $(stat -c %s "$FICHIER") octets"
}

compter() {
    pg -d "$1" -F ' ' -c "SELECT 'comptes ' || (SELECT count(*) FROM \"user\") || ', sites ' || (SELECT count(*) FROM site) || ', contrôles ' || (SELECT count(*) FROM site_check) || ', journal ' || (SELECT count(*) FROM audit_log) || ', dernière ligne du journal ' || coalesce((SELECT to_char(max(created_at), 'DD/MM/YYYY HH24:MI') FROM audit_log), 'aucune')"
}

dechiffrer_et_restaurer() {
    local cle
    IFS= read -rsp 'Collez la clé privée des sauvegardes (rien ne s'"'"'affiche) : ' cle
    echo
    [[ $cle =~ ^AGE-SECRET-KEY-1[A-Z0-9]{58}$ ]] || erreur 'ce n'"'"'est pas une clé privée « age ».'
    # Vérifiée en entier avant de toucher à la moindre base.
    age -d -i <(printf '%s\n' "$cle") "$FICHIER" >/dev/null || erreur 'cette clé n'"'"'ouvre pas cette copie, ou la copie est abîmée.'
    age -d -i <(printf '%s\n' "$cle") "$FICHIER" | restaurer_a_part "$A_PART"
}

mettre_en_service() {
    local ancienne
    ancienne=${APP}_avant_$(date +%Y%m%d_%H%M%S)
    pause_application
    remplacer_base "$A_PART" "$ancienne"
    reprise_application
    if sante; then
        dire "  L'ancienne base est gardée sous le nom « $ancienne »."
        dire "  Pour l'effacer plus tard : sudo -u postgres dropdb -p $PG_PORT $ancienne"
        return 0
    fi
    dire '  Retour à la base d'"'"'avant.'
    pause_application
    remplacer_base "$ancienne" "$A_PART"
    reprise_application
    erreur 'la base restaurée ne fonctionne pas. L'"'"'ancienne est de nouveau en service.'
}

if [ "$REMPLACER" = 0 ]; then
    titre 'Restauration à part'
    [ "$OVH" = 0 ] || telecharger
    [ -f "$FICHIER" ] || erreur 'indiquez le fichier à restaurer.'
    agir "restaurer $NOM dans la base $A_PART" dechiffrer_et_restaurer
    [ "$VERIFIER" = 0 ] || exit 0
    # Une copie ancienne peut dater d'une version précédente : elle est mise au niveau de la version installée.
    console_muette "$MIGRATION" "$CODE/current" "$A_PART" doctrine:migrations:migrate --allow-no-migration -q
    dire "  en service : $(compter "$APP")"
    dire "  restaurée  : $(compter "$A_PART")"
    dire '  Rien n'"'"'a changé pour l'"'"'application. Pour mettre la base restaurée en service : restaurer.sh --remplacer'
else
    titre 'Mise en service de la base restaurée'
    base_existe "$A_PART" && base_a_nous "$A_PART" || erreur 'aucune base restaurée. Lancez d'"'"'abord restaurer.sh FICHIER.'
    dire "  en service : $(compter "$APP")"
    dire "  restaurée  : $(compter "$A_PART")"
    agir 'mettre la base restaurée en service, et garder l'"'"'ancienne' mettre_en_service
fi
