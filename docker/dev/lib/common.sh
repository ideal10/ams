#!/usr/bin/env bash
# Shared plumbing for docker/dev/bin/* (source it, don't execute it).

AMS_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
cd "$AMS_ROOT"
# shellcheck source=ui.sh
. "$AMS_ROOT/docker/dev/lib/ui.sh"

# Parse the flags every script shares. Leaves the first non-flag argument in $ACTION.
parse_common_args() {
    ACTION=''
    local arg
    for arg in "$@"; do
        case "$arg" in
            --yes|-y) UI_YES=1 ;;
            -h|--help) sed -n '2,/^$/p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
            *) [ -n "$ACTION" ] || ACTION="$arg" ;;
        esac
    done
}

require_docker() {
    command -v docker >/dev/null || ui_die "docker is not installed (https://docs.docker.com/engine/install/)."
    docker compose version >/dev/null 2>&1 || ui_die "the docker compose plugin is missing."
    docker info >/dev/null 2>&1 || ui_die "cannot reach the docker daemon (is it running? are you in the docker group?)."
}

# Everything runs through compose with the financiero profile enabled, so the
# optional services are addressable without being started by a plain `up`.
dc() { docker compose --profile financiero "$@"; }
ams_exec() { dc exec -T -u sail laravel.test "$@"; }
ams_artisan() { ams_exec php artisan "$@"; }
fin_exec() { dc exec -T -u www-data -e HOME=/var/www financiero "$@"; }

service_running() { [ -n "$(dc ps -q --status running "$1" 2>/dev/null)" ]; }

wait_healthy() { # service [tries]
    local svc="$1" tries="${2:-60}" i
    for i in $(seq 1 "$tries"); do
        [ "$(dc ps --format '{{.Health}}' "$svc" 2>/dev/null)" = healthy ] && return 0
        sleep 2
    done
    return 1
}

http_code() { curl -s -o /dev/null -m 10 -w '%{http_code}' "$@" || true; }

random_hex() { # bytes
    od -An -N"$1" -tx1 /dev/urandom | tr -d ' \n'
}

fin_branch() { git -C financiero rev-parse --abbrev-ref HEAD 2>/dev/null; }

# Financiero's host suffix: its tenants are <tenant>.$(fin_host).
fin_host() { local d; d=$(env_get .env DEV_DOMAIN); echo "financiero.${d:-localtest.me}"; }
