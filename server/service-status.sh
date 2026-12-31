#!/bin/sh
# Écrit l'état de quelques services dans un fichier JSON, pour la page « Services » de ServerCockpit.
#
# Lecture seule : ce script n'utilise que « systemctl show » et « docker inspect ».
# Il ne demande à ces outils que l'état, la date de démarrage et le nombre de redémarrages.
#
# Usage : service-status.sh [LISTE] [FICHIER]
set -eu
umask 022
LC_ALL=C
PATH=/usr/sbin:/usr/bin:/sbin:/bin
export LC_ALL PATH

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
        running | degraded) started=$3 ;;
        *) started=null ;;
    esac
    # Le nom est déjà vérifié, les autres valeurs viennent de listes fermées : aucun caractère à protéger.
    printf '{"name":"%s","state":"%s","startedAt":%s,"restarts":%s}' "$1" "$2" "$started" "$4"
}

read_systemd() {
    if ! answer=$(TZ=UTC timeout 5 systemctl show --property=LoadState,ActiveState,ActiveEnterTimestamp,NRestarts -- "$1" 2>/dev/null); then
        print_service "$1" unknown null null
        return
    fi
    load=$(printf '%s\n' "$answer" | sed -n 's/^LoadState=//p')
    active=$(printf '%s\n' "$answer" | sed -n 's/^ActiveState=//p')
    if [ "$load" = not-found ]; then
        print_service "$1" missing null null
        return
    fi
    case "$active" in
        active | reloading) state=running ;;
        activating) state=starting ;;
        inactive | deactivating) state=stopped ;;
        failed) state=failed ;;
        *) state=unknown ;;
    esac
    print_service "$1" "$state" \
        "$(to_seconds "$(printf '%s\n' "$answer" | sed -n 's/^ActiveEnterTimestamp=//p')")" \
        "$(to_number "$(printf '%s\n' "$answer" | sed -n 's/^NRestarts=//p')")"
}

read_docker() {
    if ! answer=$(timeout 5 docker inspect --type container --format '{{.Name}} {{.State.Status}} {{.State.StartedAt}} {{.RestartCount}} {{if .State.Health}}{{.State.Health.Status}}{{else}}-{{end}}' -- "$1" 2>&1); then
        case "$answer" in
            *[Nn]'o such container'*) print_service "$1" missing null null ;;
            *) print_service "$1" unknown null null ;;
        esac
        return
    fi
    # Découpe la réponse en cinq mots, sans développer « * » ou « ? ».
    set -f
    wanted=$1
    # shellcheck disable=SC2086
    set -- $answer
    set +f
    if [ "${1:-}" != "/$wanted" ]; then
        print_service "$wanted" missing null null
        return
    fi
    case "${2:-} ${5:-}" in
        'running unhealthy') state=degraded ;;
        'running starting') state=starting ;;
        'running '*) state=running ;;
        'restarting '*) state=starting ;;
        'exited '* | 'created '* | 'paused '* | 'removing '*) state=stopped ;;
        'dead '*) state=failed ;;
        *) state=unknown ;;
    esac
    print_service "$wanted" "$state" "$(to_seconds "${3:-}")" "$(to_number "${4:-}")"
}

# Toute la liste est vérifiée avant la première commande.
[ -r "$LIST" ] || { echo "Liste illisible : $LIST" >&2; exit 1; }
number=0
systemd_names=''
docker_names=''
while read -r kind name extra || [ -n "$kind" ]; do
    number=$((number + 1))
    case "$kind" in '' | '#'*) continue ;; esac
    case "$name" in
        '' | [!A-Za-z0-9]* | *[!A-Za-z0-9@._:-]*) echo "Nom refusé, ligne $number de la liste." >&2; exit 1 ;;
    esac
    [ "${#name}" -le 128 ] && [ -z "$extra" ] || { echo "Nom refusé, ligne $number de la liste." >&2; exit 1; }
    case "$kind" in
        systemd) systemd_names="$systemd_names $name" ;;
        docker) docker_names="$docker_names $name" ;;
        *) echo "« systemd » ou « docker » attendu, ligne $number de la liste." >&2; exit 1 ;;
    esac
done <"$LIST"

print_all() {
    reader=$1
    shift
    separator=''
    for service in "$@"; do
        printf '%s' "$separator"
        separator=','
        if [ "$(date +%s)" -ge "$DEADLINE" ]; then
            print_service "$service" unknown null null
        else
            "$reader" "$service"
        fi
    done
}

# Écrit à côté, puis renomme : un lecteur voit l'ancien fichier ou le nouveau, jamais une moitié.
temporary=$(mktemp "$OUTPUT.XXXXXX")
trap 'rm -f "$temporary"' EXIT
trap 'exit 1' HUP INT TERM
{
    # La date est prise au début : si la lecture traîne, le fichier paraît plus vieux, pas plus récent.
    printf '{"version":1,"writtenAt":%s,"systemd":[' "$(date +%s)"
    # shellcheck disable=SC2086
    print_all read_systemd $systemd_names
    printf '],"docker":['
    # shellcheck disable=SC2086
    print_all read_docker $docker_names
    printf ']}\n'
} >"$temporary"
chmod 644 "$temporary"
mv -f "$temporary" "$OUTPUT"
