#!/bin/sh
# Géré par ServerCockpit. Écrit l'état de quelques services et conteneurs dans un fichier JSON.
#
# Lecture seule : ce script n'utilise que « systemctl show », « docker inspect » et « incus query ».
# Il ne demande à ces outils que l'état, la date de démarrage et le nombre de redémarrages.
# Docker et Incus ne sont appelés que si la liste les nomme : aucun des deux n'est exigé.
#
# Usage : service-status.sh [LISTE] [FICHIER]
set -eu
umask 022
LC_ALL=C
PATH=/usr/sbin:/usr/bin:/sbin:/bin
# Docker n'a pas à lire les réglages ni les identifiants de root : ce dossier n'existe pas, exprès.
DOCKER_CONFIG=/nonexistent
export LC_ALL PATH DOCKER_CONFIG

LIST=${1:-/etc/servercockpit/services.list}
OUTPUT=${2:-/var/lib/servercockpit/services.json}
# Un outil bloqué ne doit pas bloquer les autres : cinq secondes chacun, quarante en tout.
DEADLINE=$(($(date +%s) + 40))

# Date lisible vers secondes universelles, ou null.
to_seconds() {
    if [ -n "$1" ] && seconds=$(date -u -d "$1" +%s 2>/dev/null) && [ "$seconds" -gt 0 ]; then
        echo "$seconds"
    else
        echo null
    fi
}

# Nombre entier, ou null.
to_number() {
    case "$1" in
        '' | *[!0-9]*) echo null ;;
        *) echo "$1" ;;
    esac
}

print_service() {
    case "$2" in
        running | degraded) since=$3 ;;
        *) since=null ;;
    esac
    # Le nom est déjà vérifié, les autres valeurs viennent de listes fermées : aucun caractère à protéger.
    printf '{"name":"%s","state":"%s","startedAt":%s,"restarts":%s,"shortName":%s}' "$1" "$2" "$since" "$4" "$short"
}

# Une valeur dans la réponse de systemctl. Vide si elle manque ou si elle est donnée deux fois.
property() {
    printf '%s\n' "$answer" | sed -n "s/^$1=//p" | awk 'NR == 1 { value = $0 } END { if (NR == 1) print value }'
}

read_systemd() {
    if ! answer=$(TZ=UTC timeout 5 systemctl show --property=LoadState,ActiveState,ActiveEnterTimestamp,NRestarts -- "$1" 2>/dev/null); then
        print_service "$1" unknown null null
        return
    fi
    load=$(property LoadState)
    case "$load $(property ActiveState)" in
        ' '*) state=unknown ;;
        # « not-found » seul ne suffit pas : un service peut encore tourner après l'effacement de son fichier.
        'not-found inactive') state=missing ;;
        *' active' | *' reloading' | *' refreshing') state=running ;;
        *' activating') state=starting ;;
        *' inactive' | *' deactivating') state=stopped ;;
        *' failed') state=failed ;;
        *) state=unknown ;;
    esac
    case "$state" in
        missing | unknown) print_service "$1" "$state" null null ;;
        *) print_service "$1" "$state" "$(to_seconds "$(property ActiveEnterTimestamp)")" "$(to_number "$(property NRestarts)")" ;;
    esac
}

read_docker() {
    # Les avertissements vont à part : mêlés à la réponse, ils la rendraient illisible.
    if ! answer=$(timeout 5 docker inspect --type container --format '{{.Name}} {{.State.Status}} {{.State.StartedAt}} {{.RestartCount}} {{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}' -- "$1" 2>"$errors"); then
        # « missing » seulement si Docker le dit, pour ce nom exactement.
        if grep -iq '^Error.*: No such container: ' "$errors" && grep -Fq "o such container: $1" "$errors"; then
            print_service "$1" missing null null
        else
            print_service "$1" unknown null null
        fi
        return
    fi
    # Découpe la réponse en mots, sans développer « * » ou « ? ».
    set -f
    wanted=$1
    # shellcheck disable=SC2086
    set -- $answer
    set +f
    # Cinq mots, et le bon nom : Docker accepte aussi un début d'identifiant, donc un autre conteneur.
    if [ "$#" -ne 5 ] || [ "$1" != "/$wanted" ]; then
        print_service "$wanted" unknown null null
        return
    fi
    started=$(to_seconds "$3")
    restarts=$(to_number "$4")
    case "$2 $5" in
        'running unhealthy') state=degraded ;;
        'running starting') state=starting ;;
        'running healthy' | 'running none' | 'running -') state=running ;;
        'restarting '*) state=starting ;;
        'exited '* | 'created '* | 'paused '* | 'removing '*) state=stopped ;;
        'dead '*) state=failed ;;
        *) state=unknown ;;
    esac
    # Un conteneur en marche a forcément une date, et tous ont un nombre de redémarrages.
    case "$state $started $restarts" in
        'running null '* | 'degraded null '* | *' null') state=unknown restarts=null ;;
    esac
    [ "$state" != unknown ] || restarts=null
    print_service "$wanted" "$state" "$started" "$restarts"
}

# Une valeur de premier niveau dans la réponse d'Incus, qui met une valeur par ligne. Vide si elle manque ou si elle
# est donnée deux fois. Les noms choisis dans le conteneur (réseau, disque) sont plus profonds, donc jamais lus.
instance_value() {
    printf '%s\n' "$answer" | sed -n "s/^\t\"$1\": \"\([A-Za-z0-9:.+-]*\)\",\{0,1\}\$/\1/p" | awk 'NR == 1 { value = $0 } END { if (NR == 1) print value }'
}

read_incus() {
    # Cette adresse ne donne que l'état. Ni réglage, ni variable du conteneur : ils sont à une autre adresse.
    if ! answer=$(timeout 5 incus query "local:/1.0/instances/$1/state" </dev/null 2>"$errors"); then
        # « missing » seulement si Incus le dit, pour ce nom exactement.
        if grep -Fxq "Error: Failed to fetch instance \"$1\" in project \"default\": Instance not found" "$errors"; then
            print_service "$1" missing null null
        else
            print_service "$1" unknown null null
        fi
        return
    fi
    case "$(instance_value status)" in
        Running | Ready) state=running ;;
        Starting) state=starting ;;
        Stopped | Stopping | Frozen | Freezing | Aborting) state=stopped ;;
        Error) state=failed ;;
        *) state=unknown ;;
    esac
    # Incus ne compte pas les redémarrages.
    print_service "$1" "$state" "$(to_seconds "$(instance_value started_at)")" null
}

# Un nom court : 24 lettres, chiffres, espaces ou tirets. Les lettres accentuées sont comptées comme une seule.
# Elles sont écrites une par une : « À-ÿ » n'est pas compris partout.
ACCENTS=ÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞßàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿŒœŸ
is_short_name() {
    printf '%s\n' "$1" | LC_ALL=C.UTF-8 grep -Eq "^[A-Za-z0-9$ACCENTS -]{1,24}\$"
}

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
trap 'exit 1' HUP INT TERM

# Toute la liste est vérifiée avant la première commande.
[ -r "$LIST" ] || { echo "Liste illisible : $LIST" >&2; exit 1; }
# « read » saute les octets nuls sans rien dire : changés en un autre caractère interdit, ils sont refusés.
tr '\000' '\001' <"$LIST" >"$work/list"
number=0
: >"$work/list.systemd"
: >"$work/list.docker"
: >"$work/list.incus"
while read -r kind name short || [ -n "$kind" ]; do
    number=$((number + 1))
    case "$kind" in '' | '#'*) continue ;; esac
    case "$name" in
        '' | [!A-Za-z0-9]* | *[!A-Za-z0-9@._:-]*) echo "Nom refusé, ligne $number de la liste." >&2; exit 1 ;;
    esac
    [ "${#name}" -le 128 ] || { echo "Nom refusé, ligne $number de la liste." >&2; exit 1; }
    [ -z "$short" ] || is_short_name "$short" || { echo "Nom court refusé, ligne $number de la liste : 24 lettres, chiffres, espaces ou tirets au plus." >&2; exit 1; }
    case "$kind" in
        systemd | docker | incus) printf '%s %s\n' "$name" "$short" >>"$work/list.$kind" ;;
        *) echo "« systemd », « docker » ou « incus » attendu, ligne $number de la liste." >&2; exit 1 ;;
    esac
done <"$work/list"

print_all() {
    separator=''
    # La liste passe par un canal à part : les outils appelés peuvent lire l'entrée standard.
    while read -r service short <&3; do
        printf '%s' "$separator"
        separator=','
        # Le nom court est déjà vérifié : ni guillemet, ni barre oblique inverse.
        if [ -n "$short" ]; then short="\"$short\""; else short=null; fi
        if [ "$(date +%s)" -ge "$DEADLINE" ]; then
            print_service "$service" unknown null null
        else
            "read_$1" "$service"
        fi
    done 3<"$work/list.$1"
}

# Écrit à côté, puis renomme : un lecteur voit l'ancien fichier ou le nouveau, jamais une moitié.
errors=$work/errors
# Incus veut écrire ses réglages : ce dossier vide disparaît à la fin. Les réglages de root ne sont ni lus ni touchés.
INCUS_CONF=$work/incus
export INCUS_CONF
mkdir "$INCUS_CONF"
temporary=$(mktemp "$OUTPUT.XXXXXX")
trap 'rm -rf "$work" "$temporary"' EXIT
{
    # La date est prise au début : si la lecture traîne, le fichier paraît plus vieux, pas plus récent.
    printf '{"version":3,"writtenAt":%s,"systemd":[' "$(date +%s)"
    print_all systemd
    printf '],"docker":['
    print_all docker
    printf '],"incus":['
    print_all incus
    printf ']}\n'
} >"$temporary"
chmod 644 "$temporary"
mv -f "$temporary" "$OUTPUT"
