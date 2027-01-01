#!/bin/bash
# Géré par ServerCockpit. Installe ServerCockpit, le met à jour, ou revient à la version d'avant.
#
#   installer.sh --verifier         dit ce qui serait fait, sans rien changer
#   installer.sh                    installe ou met à jour, avec l'archive posée à côté de ce dossier
#   installer.sh --administrateur   crée un compte administrateur
#   installer.sh --retour           revient à la version d'avant la dernière mise à jour
#
# Ne redémarre jamais nginx, PostgreSQL, Incus ni le php-fpm des autres applications. Peut être relancé sans danger.
# shellcheck source=commun.sh disable=SC2153
. "$(dirname "$0")/commun.sh"

ACTION=installer
case "${1:-}" in
    '') ;;
    --verifier) VERIFIER=1 ;;
    --retour) ACTION=retour ;;
    --administrateur) ACTION=administrateur ;;
    *) erreur "option inconnue : $1. Voir l'en-tête de ce script." ;;
esac
VERSIONS=$CODE/versions
SECRETS=$REGLAGES/app.env
RACINE=/var/lib/servercockpit-racine
LIEN_NGINX=/etc/nginx/sites-enabled/servercockpit.conf
PREPAREE=${APP}_nouvelle
EXTENSIONS=(php8.4-pgsql php8.4-intl php8.4-mbstring php8.4-xml)
PAQUETS=(php8.4-cli php8.4-fpm "${EXTENSIONS[@]}" age rclone acl curl openssl)
NOM_ARCHIVE='servercockpit-([0-9]{8}-[0-9]{6}-[0-9a-f]{12})'

# --- Contrôles, avant le premier changement ---------------------------------------------------------------------

commande_coupee() { echo "sudo servercockpit-mise-a-jour ~/servercockpit-$(lire_etat en-cours CIBLE).tar.gz"; }

trouver_archive() {
    local dossier racine
    racine=$(dirname "$ICI")
    dossier=$(dirname "$racine")
    [[ $(basename "$racine") =~ ^$NOM_ARCHIVE$ ]] || erreur 'ce script se lance depuis le dossier de l'"'"'archive, par exemple /root/servercockpit-installation/servercockpit-…/server.'
    VERSION=${BASH_REMATCH[1]}
    ARCHIVE=$dossier/servercockpit-$VERSION.tar.gz
    [ -f "$ARCHIVE" ] && [ -f "$ARCHIVE.sha256" ] || erreur "l'archive ou son empreinte manque : $ARCHIVE et $ARCHIVE.sha256."
    (cd "$dossier" && sha256sum --status -c "$ARCHIVE.sha256") || erreur 'l'"'"'archive ne correspond pas à son empreinte. Copiez-la de nouveau.'
    CIBLE=$VERSIONS/$VERSION
    dire "  archive entière : version $VERSION"
}

controler_serveur() {
    local libre
    command -v nginx >/dev/null && systemctl is-active -q nginx || erreur 'nginx n'"'"'est pas en marche.'
    nginx -t 2>"$TRAVAIL/nginx" || { cat "$TRAVAIL/nginx" >&2; erreur 'nginx refuse déjà sa configuration. Réparez-la d'"'"'abord : ce script ne s'"'"'appuie pas dessus.'; }
    lire_postgres
    libre=$(df --output=avail -k /opt | tail -n 1)
    [ "$libre" -gt 1048576 ] || erreur 'il faut au moins 1 Go libre dans /opt.'
    [[ $(reglage CLE_SAUVEGARDE) =~ ^age1[a-z0-9]{58}$ ]] || erreur 'CLE_SAUVEGARDE est vide ou mal écrite dans installation.conf.'
    if [ -e "$LIEN_NGINX" ] || [ -L "$LIEN_NGINX" ]; then
        [ "$(readlink "$LIEN_NGINX")" = "$REGLAGES/nginx.conf" ] || erreur "$LIEN_NGINX existe déjà et n'a pas été créé par ces scripts."
    fi
    if id "$APP" >/dev/null 2>&1; then
        [ "$(getent passwd "$APP" | cut -d: -f5)" = "$MARQUE" ] || erreur "un compte système « $APP » existe déjà et n'a pas été créé par ces scripts."
    fi
    if base_existe "$APP"; then base_a_nous "$APP" || erreur "une base « $APP » existe déjà et n'a pas été créée par ces scripts."; fi
    if [ -f "$ETAT/en-cours" ] && [ "$(lire_etat en-cours CIBLE)" != "$VERSION" ]; then
        erreur "l'installation de la version $(lire_etat en-cours CIBLE) a été coupée. Terminez-la d'abord : $(commande_coupee)"
    fi
    dire '  nginx, PostgreSQL 17 et la place libre : corrects'
}

# Les autres applications partagent les extensions de PHP. On le dit, et on attend un accord.
demander_pour_php() {
    local paquet manque=()
    for paquet in "${EXTENSIONS[@]}"; do paquet_present "$paquet" || manque+=("$paquet"); done
    if [ "${#manque[@]}" = 0 ] || ! systemctl is-active -q php8.4-fpm; then return 0; fi
    titre 'Votre accord est nécessaire'
    cat <<F
  Il manque à PHP : ${manque[*]}.
  D'habitude, Debian redémarre php8.4-fpm après cet ajout. Les pages PHP de vos autres applications seraient coupées un instant.
  Ce script empêche ce redémarrage. Il reste un effet : vos autres applications auront ces extensions
  le jour où php8.4-fpm redémarrera, par exemple après une mise à jour de Debian.
F
    if [ "$VERIFIER" = 1 ]; then
        dire '  demanderait : votre accord, avant tout changement'
    elif [ -n "${SERVERCOCKPIT_GUIDE:-}" ]; then
        dire '  Votre accord vient d'"'"'être donné, avec cette explication.'
    else
        demander_accord 'Ajouter ces extensions, sans redémarrer php8.4-fpm ?'
    fi
}

# Le numéro des programmes partagés : il change s'ils redémarrent.
voisins() {
    local u
    for u in nginx php8.4-fpm "postgresql@17-$PG_GRAPPE"; do printf '%s %s\n' "$u" "$(systemctl show -p MainPID --value "$u")"; done
}

comparer_voisins() {
    voisins >"$TRAVAIL/voisins.apres"
    if ! cmp -s "$TRAVAIL/voisins" "$TRAVAIL/voisins.apres"; then
        diff "$TRAVAIL/voisins" "$TRAVAIL/voisins.apres" >&2 || true
        erreur 'un programme partagé a redémarré pendant ce script. Vérifiez vos autres applications.'
    fi
    dire '  nginx, php8.4-fpm et PostgreSQL : toujours les mêmes programmes, non redémarrés'
}

# --- Comptes, secrets, base -------------------------------------------------------------------------------------

creer_comptes() {
    local d options=(--system --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin --comment "$MARQUE")
    id "$APP" >/dev/null 2>&1 || agir "compte système $APP" useradd "${options[@]}" --user-group "$APP"
    # Le compte des migrations lit les réglages par le groupe. L'application, elle, ne peut pas se servir de lui.
    id "$MIGRATION" >/dev/null 2>&1 || agir "compte système $MIGRATION" useradd "${options[@]}" --gid "$APP" "$MIGRATION"
    dossier "$REGLAGES" 755 root:root
    dossier "$ETAT" 700 root:root
    dossier "$CODE" 755 root:root
    dossier "$VERSIONS" 755 root:root
    dossier "$RACINE" 755 root:root
    dossier /var/lib/servercockpit 755 root:root
    dossier "$DONNEES" 750 "$APP:$APP"
    # Dans cette racine presque vide, les programmes se trouvent par les mêmes raccourcis que dans Debian.
    for d in bin sbin lib lib64; do [ -L "$RACINE/$d" ] || ln -s "usr/$d" "$RACINE/$d"; done
    for d in sessions pools lock; do dossier "$DONNEES/$d" 700 "$APP:$APP"; done
}

# La clé de l'application est créée une seule fois, ici, et n'est jamais affichée.
ecrire_secrets() {
    local cle=''
    if [ -f "$SECRETS" ]; then cle=$(sed -n 's/^APP_SECRET=//p' "$SECRETS"); fi
    [[ $cle =~ ^[0-9a-f]{64}$ ]] || cle=$(openssl rand -hex 32)
    poser "$SECRETS" 640 "root:$APP" <<F
# $MARQUE. Réglages de l'application, créés sur ce serveur. Ne les copiez nulle part.
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=$cle
DATABASE_URL="postgresql://$APP@localhost/$APP?host=/run/postgresql&port=$PG_PORT&serverVersion=17&charset=utf8"
APP_OS_RELEASE_PATH=/usr/lib/os-release
APP_DISK_PATH=/usr
APP_SITES_REFUSED_NETWORKS=$VPN_RESEAU
F
}

creer_role() { # nom, nombre de connexions
    if [ "$(pg -c "SELECT count(*) FROM pg_roles WHERE rolname = '$1'")" = 0 ]; then
        agir "compte PostgreSQL $1, sans mot de passe" pg -c "CREATE ROLE $1 LOGIN CONNECTION LIMIT $2" -c "COMMENT ON ROLE $1 IS '$MARQUE'"
        return 0
    fi
    [ "$(pg -c "SELECT shobj_description(oid, 'pg_authid') FROM pg_roles WHERE rolname = '$1'")" = "$MARQUE" ] || erreur "un compte PostgreSQL « $1 » existe déjà et n'a pas été créé par ces scripts."
    # Une désinstallation lui a peut-être retiré ce droit.
    pg -c "ALTER ROLE $1 LOGIN CONNECTION LIMIT $2"
}

# Quatre lignes en tête : nos deux comptes n'ouvrent que nos bases. Les lignes des autres ne changent pas.
ecrire_hba() {
    local fichier
    fichier=$(pg -c 'SHOW hba_file')
    {
        echo "# $MARQUE, début. Ces comptes n'ouvrent que leurs bases."
        echo "local $APP $APP peer"
        echo "local $APP,$PREPAREE,${APP}_restauration $MIGRATION peer"
        echo "local all $APP,$MIGRATION reject"
        echo "host all $APP,$MIGRATION all reject"
        echo "# $MARQUE, fin."
        sed "/^# $MARQUE, début/,/^# $MARQUE, fin/d" "$fichier"
    } >"$TRAVAIL/hba"
    if cmp -s "$TRAVAIL/hba" "$fichier"; then
        deja 'accès à PostgreSQL'
        return 0
    fi
    cp -p "$fichier" "$TRAVAIL/hba.avant"
    remplacer_hba "$TRAVAIL/hba" "$fichier"
    if [ "$(pg -c 'SELECT count(*) FROM pg_hba_file_rules WHERE error IS NOT NULL')" != 0 ]; then
        remplacer_hba "$TRAVAIL/hba.avant" "$fichier"
        erreur 'PostgreSQL ne comprend pas le nouveau fichier d'"'"'accès. L'"'"'ancien est remis, rien n'"'"'a été rechargé.'
    fi
    pg -c 'SELECT pg_reload_conf()' >/dev/null
    dire '  fait : accès à PostgreSQL, rechargé sans couper aucune connexion'
}

migrations_presentes() { find "$1/migrations" -name 'Version*.php' -printf '%f\n' | sed 's/\.php$//' | sort; }
migrations_faites() {
    if [ -n "$(pg -d "$1" -c "SELECT to_regclass('public.doctrine_migration_versions')")" ]; then
        pg -d "$1" -c 'SELECT version FROM doctrine_migration_versions' | sed 's/.*\\//' | sort
    fi
}
migrer() { console_muette "$MIGRATION" "$CIBLE" "$1" doctrine:migrations:migrate --allow-no-migration -q; }

# --- Version ----------------------------------------------------------------------------------------------------

effacer_version() { rm -rf "${VERSIONS:?}/${1:?}"; }

# Chaque version a son dossier. Il n'est terminé que si le fichier « .complet » est là.
preparer_version() {
    if [ -f "$CIBLE/.complet" ]; then
        deja "version $VERSION dans $CIBLE"
        return 0
    fi
    effacer_version "$VERSION"
    install -d -m 755 "$CIBLE"
    tar -xzf "$ARCHIVE" -C "$CIBLE" --strip-components=1 --no-same-owner
    [ -s "$CIBLE/vendor/autoload_runtime.php" ] && [ -s "$CIBLE/server/installer.sh" ] || erreur 'l'"'"'archive est incomplète.'
    install -d -m 755 "$CIBLE/var" "$CIBLE/var/cache"
    ln -s "$SECRETS" "$CIBLE/.env.local"
    ln -s "$DONNEES/pools" "$CIBLE/var/cache/pools"
    ln -s "$DONNEES/lock" "$CIBLE/var/lock"
    # Le cache est préparé par un compte sans pouvoir, puis rendu à root : l'application ne peut que le lire.
    install -d -m 755 -o "$MIGRATION" "$CIBLE/var/cache/prod"
    console_muette "$MIGRATION" "$CIBLE" "$APP" cache:warmup -q
    chown -R root:root "$CIBLE/var/cache/prod"
    chmod -R a+rX,go-w "$CIBLE"
    touch "$CIBLE/.complet"
    dire "  fait : version $VERSION dans $CIBLE"
}

commande() { # nom, script, option éventuelle
    printf '#!/bin/sh\n# %s.\nexec /bin/bash %s "$@"\n' "$MARQUE" "$OUTILS/$2${3:+ $3}" | poser "/usr/local/sbin/$1" 755 root:root
}

# Tout ce qui vit hors du dossier de la version. Refait à l'identique pour revenir en arrière.
poser_systeme() { # $1 : dossier server/ de la version
    local source=$1 f nginx
    nginx=$(awk '$1 == "user" { sub(/;.*/, "", $2); print $2; exit }' /etc/nginx/nginx.conf)
    [[ $nginx =~ ^[a-z_][a-z0-9_-]*$ ]] || erreur 'le compte de nginx est introuvable dans /etc/nginx/nginx.conf.'
    for f in commun installer installer-vpn certificat sauvegarder restaurer reglages ouvrir desinstaller service-status; do
        poser "$OUTILS/$f.sh" 755 root:root <"$source/$f.sh"
    done
    commande servercockpit-mise-a-jour ouvrir.sh
    commande servercockpit-retour installer.sh --retour
    commande servercockpit-reglages reglages.sh
    poser "$REGLAGES/php.ini" 644 root:root <"$source/php.ini"
    sed "s/@NGINX@/$nginx/" "$source/php-fpm.conf" | poser "$REGLAGES/php-fpm.conf" 644 root:root
    for f in "$source"/systemd/*; do poser "/etc/systemd/system/$(basename "$f")" 644 root:root <"$f"; done
    poser "$REGLAGES/nginx-entetes.conf" 644 root:root <"$source/nginx/entetes.conf"
    poser "$REGLAGES/nginx-php.conf" 644 root:root <"$source/nginx/php.conf"
    sed -e "s|@RESEAU@|$VPN_RESEAU|g" -e "s|@ADRESSE@|$VPN_ADRESSE|g" -e "s|@DOMAINE@|$DOMAINE|g" "$source/nginx/servercockpit.conf" | poser "$REGLAGES/nginx.conf" 644 root:root
    poser /etc/sysctl.d/60-servercockpit.conf 644 root:root <<F
# $MARQUE. nginx peut démarrer même si le VPN est arrêté : sans cela, aucun site du serveur ne répondrait.
net.ipv4.ip_nonlocal_bind = 1
F
    [ "$VERIFIER" = 1 ] || systemctl daemon-reload
}

# La première liste montre de quoi vérifier que tout marche. Ensuite, elle est à vous.
ecrire_liste() {
    if [ -e "$REGLAGES/services.list" ]; then
        deja "$REGLAGES/services.list, gardée telle quelle"
        return 0
    fi
    { grep '^#' "$CIBLE/server/services.example.list"; printf 'systemd nginx.service Serveur web\nsystemd postgresql@17-%s.service Base\nsystemd servercockpit-web.service Cockpit\n' "$PG_GRAPPE"; } >"$TRAVAIL/liste"
    agir "$REGLAGES/services.list" install -m 644 "$TRAVAIL/liste" "$REGLAGES/services.list"
}

brancher_nginx() {
    local f nouveau=0
    sysctl -q -p /etc/sysctl.d/60-servercockpit.conf
    if [ ! -L "$LIEN_NGINX" ]; then ln -s "$REGLAGES/nginx.conf" "$LIEN_NGINX"; nouveau=1; fi
    if ! nginx -t 2>"$TRAVAIL/nginx"; then
        cat "$TRAVAIL/nginx" >&2
        for f in nginx.conf nginx-php.conf nginx-entetes.conf; do reprendre "$REGLAGES/$f"; done
        [ "$nouveau" = 0 ] || rm -f "$LIEN_NGINX"
        erreur 'nginx refuse la configuration de ServerCockpit. Elle est retirée, et nginx continue comme avant.'
    fi
    nginx -T >"$TRAVAIL/nginx" 2>/dev/null
    grep -qF "# configuration file $LIEN_NGINX:" "$TRAVAIL/nginx" || { rm -f "$LIEN_NGINX"; erreur "nginx ne lit pas /etc/nginx/sites-enabled : sa configuration n'est pas celle de Debian."; }
    systemctl reload nginx
    dire '  fait : nginx rechargé, sans redémarrage'
}

debrancher_nginx() {
    if [ ! -L "$LIEN_NGINX" ]; then return 0; fi
    rm -f "$LIEN_NGINX"
    systemctl reload nginx
}

# --- Bascule ----------------------------------------------------------------------------------------------------

lire_etat() { sed -n "s/^$2=//p" "$ETAT/$1"; } # fichier, nom
noter_en_cours() { # base d'avant, vide si elle n'a pas changé
    printf 'CIBLE=%s\nANCIENNE=%s\nBASE=%s\n' "$VERSION" "$ANCIENNE" "$1" >"$ETAT/en-cours.nouveau"
    mv -f "$ETAT/en-cours.nouveau" "$ETAT/en-cours"
}
version_actuelle() { if [ -L "$CODE/current" ]; then basename "$(readlink "$CODE/current")"; fi; }

pointer() {
    ln -sfn "$VERSIONS/$1" "$CODE/current.nouveau"
    mv -fT "$CODE/current.nouveau" "$CODE/current"
}

verifier_sante() {
    local essai
    # Le rechargement de nginx et le premier démarrage demandent un instant.
    for essai in 1 2 3 4 5 6; do
        if sante >"$TRAVAIL/sante.texte"; then cat "$TRAVAIL/sante.texte"; return 0; fi
        [ "$essai" = 6 ] || sleep 1
    done
    cat "$TRAVAIL/sante.texte"
    return 1
}

# Remet la version $1, et la base $2 si la mise à jour l'avait changée.
remettre() {
    local abandon
    pause_application
    if [ -n "$2" ] && base_existe "$2"; then
        abandon=${APP}_abandonnee_$(date +%Y%m%d_%H%M%S)
        remplacer_base "$2" "$abandon"
        dire "  base d'avant remise. L'autre est gardée sous le nom « $abandon »."
    fi
    poser_systeme "$VERSIONS/$1/server" >/dev/null
    pointer "$1"
    reprise_application
    # Après les pages : sinon ServerCockpit se dirait lui-même arrêté, pendant une minute.
    systemctl start servercockpit-status.service
    brancher_nginx
    verifier_sante
}

EN_BASCULE=0
terminer() {
    local code=$? retour
    trap - ERR EXIT
    trap '' INT TERM HUP
    set +e
    if [ "$EN_BASCULE" = 1 ] && [ "$code" != 0 ]; then
        if [ -n "$ANCIENNE" ]; then
            dire "Retour à la version $ANCIENNE..."
            # Dans un autre processus, hors de toute condition : c'est ainsi qu'une erreur arrête vraiment le retour.
            (set -eE; trap 'exit 1' ERR; remettre "$ANCIENNE" "$(if [ -f "$ETAT/en-cours" ]; then lire_etat en-cours BASE; fi)")
            retour=$?
            if [ "$retour" = 0 ]; then
                rm -f "$ETAT/en-cours"
                echo "La version $ANCIENNE est de nouveau en service. La version $VERSION n'est pas installée." >&2
            else
                echo 'LE RETOUR A ÉCHOUÉ. Vos autres applications ne sont pas concernées. Relancez ce script, et gardez ce texte.' >&2
            fi
        else
            pause_application
            debrancher_nginx
            echo 'ServerCockpit est arrêté et retiré de nginx. Corrigez, puis relancez ce script. Détails : journalctl -u servercockpit-web' >&2
        fi
    fi
    rm -rf "${TRAVAIL:?}"
    exit "$code"
}

basculer() {
    local a_faire base='' prevue
    migrations_faites "$APP" >"$TRAVAIL/faites"
    migrations_presentes "$CIBLE" >"$TRAVAIL/presentes"
    a_faire=$(comm -13 "$TRAVAIL/faites" "$TRAVAIL/presentes")
    [ -z "$(comm -23 "$TRAVAIL/faites" "$TRAVAIL/presentes")" ] || erreur 'la base vient d'"'"'une version plus récente que cette archive. Pour revenir en arrière : installer.sh --retour'

    if [ "$ANCIENNE" = "$VERSION" ] && [ -z "$a_faire" ]; then
        # Reprise d'une mise à jour coupée après la bascule : en cas d'échec, on sait encore où revenir.
        ANCIENNE=''
        if [ -f "$ETAT/en-cours" ]; then ANCIENNE=$(lire_etat en-cours ANCIENNE); fi
        [ -z "$ANCIENNE" ] || EN_BASCULE=1
        deja "version $VERSION en service"
        donner_droits "$APP"
        if [ "$CHANGE" = 1 ] || ! systemctl is-active -q servercockpit-web.service; then
            systemctl restart servercockpit-web.service
            dire '  fait : pages de ServerCockpit redémarrées'
        fi
        return 0
    fi

    # Reprise d'une mise à jour coupée après l'échange des bases : celle d'avant est déjà de côté.
    if [ -f "$ETAT/en-cours" ]; then
        prevue=$(lire_etat en-cours BASE)
        if [ -n "$prevue" ] && base_existe "$prevue"; then base=$prevue; fi
    fi
    EN_BASCULE=1
    pause_application
    if [ -n "$a_faire" ] && [ -s "$TRAVAIL/faites" ]; then
        # La base en service n'est jamais modifiée : une copie est mise à niveau, puis prend sa place.
        if base_existe "$PREPAREE"; then
            base_a_nous "$PREPAREE" || erreur "la base $PREPAREE existe et n'a pas été créée par ces scripts."
            pg -c "DROP DATABASE $PREPAREE"
        fi
        copier_base "$PREPAREE"
        migrer "$PREPAREE"
        base=${APP}_avant_$(date +%Y%m%d_%H%M%S)
        noter_en_cours "$base"
        remplacer_base "$PREPAREE" "$base"
        dire "  fait : base mise à niveau. Celle d'avant est gardée sous le nom « $base »."
    else
        noter_en_cours "$base"
        migrer "$APP"
        donner_droits "$APP"
        dire '  fait : base prête'
    fi
    pointer "$VERSION"
    dire "  fait : version $VERSION mise en service"
}

ranger_versions() {
    local garder v
    garder=$VERSION$'\n'$(if [ -f "$ETAT/precedente" ]; then lire_etat precedente ANCIENNE; fi)
    find "$VERSIONS" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | while read -r v; do
        if ! grep -Fxq "$v" <<<"$garder"; then
            effacer_version "$v"
            dire "  ancienne version effacée : $v"
        fi
    done
}

# --- Actions ----------------------------------------------------------------------------------------------------

installer() {
    local u
    titre 'Contrôles'
    trouver_archive
    lire_domaine
    controler_serveur
    demander_pour_php
    voisins >"$TRAVAIL/voisins"

    # Ces deux scripts ne font que ce qui manque.
    if [ "$VERIFIER" = 1 ]; then
        bash "$ICI/installer-vpn.sh" --verifier
        bash "$ICI/certificat.sh" --verifier
        titre 'Programmes'
        installer_paquets "${PAQUETS[@]}"
        if [ -f "$REGLAGES/vpn.conf" ]; then
            lire_vpn
            titre 'Fichiers'
            poser_systeme "$ICI"
        fi
        dire '  ferait : comptes, base, version, sauvegarde, mise en service, contrôle de santé'
        return 0
    fi
    bash "$ICI/installer-vpn.sh"
    bash "$ICI/certificat.sh"
    lire_vpn

    titre 'Programmes'
    installer_paquets "${PAQUETS[@]}"
    php-fpm8.4 -t 2>"$TRAVAIL/fpm" || { cat "$TRAVAIL/fpm" >&2; erreur 'php8.4-fpm refuserait de démarrer avec ces extensions. Il tourne encore : ne le redémarrez pas avant d'"'"'avoir réparé.'; }
    comparer_voisins

    titre 'Comptes et réglages'
    creer_comptes
    ecrire_secrets
    creer_role "$APP" 20
    creer_role "$MIGRATION" 5
    ecrire_hba

    titre 'Version'
    ANCIENNE=$(version_actuelle)
    preparer_version
    if [ -n "$ANCIENNE" ] && [ "$ANCIENNE" != "$VERSION" ]; then sauvegarder_avant "$CIBLE/server"; fi
    poser_systeme "$CIBLE/server"
    ecrire_liste
    base_existe "$APP" || agir "base $APP" creer_base "$APP"

    titre 'Mise en service'
    trap terminer EXIT
    # Une coupure demandée au clavier passe par le même chemin qu'une erreur.
    trap 'exit 130' INT TERM HUP
    basculer
    systemctl enable -q servercockpit-web.service
    reprise_application
    # Après les pages : sinon ServerCockpit se dirait lui-même arrêté, pendant une minute.
    systemctl start servercockpit-status.service
    brancher_nginx
    verifier_sante || erreur 'ServerCockpit ne répond pas correctement.'
    # Dans cet ordre : une coupure entre les deux garde la nouvelle version, et la relance finit le travail.
    EN_BASCULE=0
    if [ -f "$ETAT/en-cours" ]; then mv -f "$ETAT/en-cours" "$ETAT/precedente"; fi
    for u in "${MINUTEURS[@]}"; do systemctl enable -q --now "$u.timer"; done
    dire '  fait : tâches régulières en marche'
    ranger_versions
    if [ -z "$(find "$COPIES" -name 'base-*.dump.age' 2>/dev/null)" ]; then sauvegarder_avant "$OUTILS"; fi

    titre 'Autres applications'
    comparer_voisins
    resumer
}

resumer() {
    titre 'Résultat'
    dire "  ServerCockpit $VERSION répond à https://$DOMAINE, par le VPN seulement."
    # Le guide le dira lui-même, après ses questions.
    [ -n "${SERVERCOCKPIT_GUIDE:-}" ] || resumer_reste
}

revenir() {
    local base
    titre 'Retour à la version précédente'
    lire_domaine
    lire_vpn
    lire_postgres
    voisins >"$TRAVAIL/voisins"
    [ ! -f "$ETAT/en-cours" ] || erreur "l'installation de la version $(lire_etat en-cours CIBLE) a été coupée. Terminez-la d'abord : $(commande_coupee)"
    [ -f "$ETAT/precedente" ] && [ -n "$(lire_etat precedente ANCIENNE)" ] || erreur 'aucune version précédente. Rien n'"'"'a été changé.'
    ANCIENNE=$(lire_etat precedente ANCIENNE)
    base=$(lire_etat precedente BASE)
    [ "$(version_actuelle)" = "$(lire_etat precedente CIBLE)" ] || [ "$(version_actuelle)" = "$ANCIENNE" ] || erreur 'la version en service n'"'"'est pas celle attendue.'
    [ -f "$VERSIONS/$ANCIENNE/.complet" ] || erreur "la version $ANCIENNE n'est plus sur le serveur."
    dire "  en service : $(version_actuelle). Retour à : $ANCIENNE."
    if [ -n "$base" ] && base_existe "$base"; then
        dire "  La mise à jour avait changé la base. Le retour remet celle d'avant : ce qui a été écrit depuis ne sera plus visible."
        dire '  Rien n'"'"'est effacé : la base actuelle est sauvegardée et gardée à côté.'
    fi
    demander_accord 'Revenir ?'
    sauvegarder_avant "$OUTILS"
    # Sans « || » : il empêcherait le script de s'arrêter à la première erreur.
    remettre "$ANCIENNE" "$base"
    rm -f "$ETAT/precedente"
    comparer_voisins
    dire "  La version $ANCIENNE est en service."
}

creer_administrateur() {
    [ -t 0 ] || erreur 'à lancer dans un terminal : le mot de passe se saisit au clavier.'
    [ -L "$CODE/current" ] || erreur 'ServerCockpit n'"'"'est pas encore installé.'
    local code=0
    runuser -u "$APP" -- env -i PATH=/usr/bin:/bin HOME=/nonexistent LC_ALL=C.UTF-8 "TERM=${TERM:-linux}" \
        php8.4 "$CODE/current/bin/console" app:create-admin 2>"$TRAVAIL/console" || code=$?
    # Les avertissements de PHP pour les développeurs ne sont pas montrés. Le reste l'est.
    grep -v '"channel":"deprecation"' "$TRAVAIL/console" >&2 || true
    return "$code"
}

preparer_script
case "$ACTION" in
    installer) installer ;;
    retour) revenir ;;
    administrateur) creer_administrateur ;;
esac
