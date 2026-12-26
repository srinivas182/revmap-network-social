#!/usr/bin/env bash
# Puts one version live. If it does not become healthy, the last version returns.
#   deploy/deploy.sh <version>
#   deploy/deploy.sh --undo
set -euo pipefail
cd "$(dirname "$0")/.."

state=deploy/.state
mkdir -p "$state"
current=$(cat "$state/current" 2>/dev/null || true)
previous=$(cat "$state/previous" 2>/dev/null || true)

exec 9>"$state/lock"
flock -n 9 || { echo "Another deploy is running."; exit 1; }

start() {
    SRE_VERSION="$1" docker compose up --detach --no-build --wait --wait-timeout "${SRE_WAIT:-120}" app worker worker-events worker-feeds worker-reels worker-data scheduler live ssr
}

# Another project on this server may clear images, or the names of them. Containers that never run hold
# the version that is live and the one before. Everything older goes, so the disk does not fill.
parts() {
    local image
    image=$(SRE_VERSION=any docker compose config --images app | head -1)
    echo "${image%:*}" "${image%:*}-ssr"
}

keep() {
    local part held versions
    versions=$(cat "$state/current" "$state/previous" 2>/dev/null | sort -u | grep . || true)
    for part in $(parts); do
        for held in $versions; do
            docker inspect "sre-keep-${part##*/}-$held" >/dev/null 2>&1 || docker create --name "sre-keep-${part##*/}-$held" "$part:$held" true >/dev/null
        done
        docker ps -a --filter "name=^sre-keep-${part##*/}-" --format '{{.Image}} {{.Names}}' | while read -r _ held; do
            grep -qxF "${held#"sre-keep-${part##*/}-"}" <<<"$versions" || [[ "$held" == *-ssr-* && "$part" != *-ssr ]] || docker rm "$held" >/dev/null
        done
        # Versions that were built here, not fetched, stay.
        [[ "${SRE_PULL:-yes}" == "no" ]] || docker images "$part" --format '{{.Tag}}' | grep -vxF "$versions" | sed "s|^|$part:|" | xargs -r docker rmi >/dev/null 2>&1 || true
    done
}

# Gives a held version its name back, when someone cleared it.
bring_back() {
    local part held
    for part in $(parts); do
        docker image inspect "$part:$1" >/dev/null 2>&1 && continue
        held=$(docker inspect -f '{{.Image}}' "sre-keep-${part##*/}-$1" 2>/dev/null || true)
        [[ -z "$held" ]] || docker tag "$held" "$part:$1"
    done
}

if [[ "${1:-}" == "--undo" ]]; then
    [[ -n "$previous" ]] || { echo "There is no earlier version."; exit 1; }
    bring_back "$previous"
    start "$previous"
    echo "$current" > "$state/previous"
    echo "$previous" > "$state/current"
    keep || true
    echo "Back on $previous."
    exit 0
fi

version="${1:?Give a version, such as deploy/deploy.sh abc1234}"
[[ "$version" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "That version name is not valid."; exit 1; }

[[ "${SRE_PULL:-yes}" == "no" ]] || SRE_VERSION="$version" docker compose pull --quiet app ssr

# Database changes only add. The version before must keep working with them.
migrate() { SRE_VERSION="$version" docker compose run --rm --no-deps -T app php artisan migrate --force --isolated; }

if migrate && start "$version"; then
    [[ "$current" == "$version" ]] || echo "$current" > "$state/previous"
    echo "$version" > "$state/current"
    echo "$version is live."
    # On a test server, new parts of the pages get their sample content too. On a live server this does nothing.
    SRE_VERSION="$version" docker compose exec -T app php artisan platform:samples --update || echo "The samples were not updated."
    keep || true
else
    echo "$version did not start well."
    SRE_VERSION="$version" docker compose logs --tail 40 app || true
    if [[ -n "$current" ]]; then
        bring_back "$current"
        start "$current"
        echo "Back on $current. Nothing was lost."
    fi
    exit 1
fi
