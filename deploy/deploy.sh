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

if [[ "${1:-}" == "--undo" ]]; then
    [[ -n "$previous" ]] || { echo "There is no earlier version."; exit 1; }
    start "$previous"
    echo "$current" > "$state/previous"
    echo "$previous" > "$state/current"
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
else
    echo "$version did not start well."
    SRE_VERSION="$version" docker compose logs --tail 40 app || true
    if [[ -n "$current" ]]; then
        start "$current"
        echo "Back on $current. Nothing was lost."
    fi
    exit 1
fi
