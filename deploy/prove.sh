#!/usr/bin/env bash
# Proves on a clean computer: deploy, deploy again, undo, and safe return after a bad version.
set -euo pipefail
cd "$(dirname "$0")/.."
export SRE_IMAGE=sre-proof SRE_PULL=no SRE_WAIT=60 SRE_ENV_FILE=deploy/.state/proof.env COMPOSE_PROFILES=
mkdir -p deploy/.state
rm -f deploy/.state/current deploy/.state/previous

sed -e "s#^APP_KEY=.*#APP_KEY=base64:$(openssl rand -base64 32)#" -e "s#^BACKUP_KEY=.*#BACKUP_KEY=$(openssl rand -base64 32)#" \
    -e 's#^BACKUP_FILES_DISK=.*#BACKUP_FILES_DISK=backups#' -e 's#^APP_ENV=.*#APP_ENV=production#' -e 's#^APP_DEBUG=.*#APP_DEBUG=false#' -e "s#^REVERB_APP_KEY=.*#REVERB_APP_KEY=proof-key#" -e "s#^REVERB_APP_SECRET=.*#REVERB_APP_SECRET=$(openssl rand -hex 20)#" web/.env.example > "$SRE_ENV_FILE"

build() { docker build -q -f web/Dockerfile --target app --build-arg VERSION="$1" -t "sre-proof:$1" .; docker build -q -f web/Dockerfile --target ssr -t "sre-proof-ssr:$1" .; }
live() { docker compose exec -T app printenv APP_VERSION; }
expect() { [[ "$(live)" == "$1" ]] || { echo "FAILED: expected $1, found $(live)"; exit 1; }; echo "PROVED: $2"; }

build one
build two
printf 'FROM sre-proof:two\nENV APP_VERSION=broken\nCMD ["false"]\n' | docker build -q -t sre-proof:broken -
docker tag sre-proof-ssr:two sre-proof-ssr:broken

SRE_VERSION=one docker compose --profile local up --detach --no-build --wait postgres valkey mailpit

deploy/deploy.sh one
expect one "a version goes live"
page=$(curl -fsS http://127.0.0.1:8000/)
grep -q 'data-server-rendered' <<<"$page" || { echo "FAILED: the page was not made on the server"; exit 1; }
echo "PROVED: pages are made on the server"
hello=$(curl -sN --max-time 4 --http1.1 -H "Connection: Upgrade" -H "Upgrade: websocket" -H "Sec-WebSocket-Version: 13" -H "Sec-WebSocket-Key: c3JlLXByb29mLTEyMzQ1Ng==" -H "Origin: http://localhost" "http://127.0.0.1:8000/app/proof-key?protocol=7" | tr -d '\0' || true)
grep -q 'connection_established' <<<"$hello" || { echo "FAILED: the live line did not answer"; docker compose logs --tail 30 live; exit 1; }
echo "PROVED: the live line answers on the address of the site"
deploy/deploy.sh two
expect two "a new version replaces it"
deploy/deploy.sh --undo
expect one "it can be undone"
if deploy/deploy.sh broken; then echo "FAILED: a broken version was accepted"; exit 1; fi
expect one "a broken version is refused and the last good one returns"

if SRE_VERSION=one docker compose run --rm -T --no-deps -e SRE_TEST_CODE=true app php artisan about; then echo "FAILED: a live server started with the test code on"; exit 1; fi
echo "PROVED: a live server does not start while the test code 123456 is on"

SRE_VERSION=one docker compose --profile virus up --detach --no-build --wait --wait-timeout 420 virus
docker compose exec -T app php artisan shield:try-files
SRE_VERSION=one docker compose --profile virus rm --stop --force --volumes virus
echo "PROVED: the real virus check passes a clean text and finds the harmless sample"

docker compose exec -T app php artisan platform:backup
docker compose exec -T app php artisan platform:verify-backup
echo "PROVED: a backup is made and restored in the real image"

# The first server is gone. All that is left is one backup file, the copied files and the two keys.
docker compose exec -T app sh -c 'mkdir -p storage/app/private/proof && echo "a private file" > storage/app/private/proof/one'
docker compose exec -T postgres psql -q -U sre -d sre -c "insert into users (name, email, created_at, updated_at) values ('Proof', 'proof@example.test', now(), now())"
rm -rf deploy/.state/rescued && mkdir -p deploy/.state/rescued
docker compose exec -T app php artisan platform:backup
docker compose exec -T app php artisan platform:copy-files --full
docker compose exec -T app chmod -R a+rX storage/app/backups
docker compose cp app:/app/storage/app/backups/. deploy/.state/rescued
docker compose --profile local down --volumes --timeout 20
start=$SECONDS
export COMPOSE_PROJECT_NAME=sre-second
SRE_VERSION=one docker compose --profile local up --detach --no-build --wait postgres valkey mailpit
SRE_VERSION=one docker compose run --rm -T --no-deps --entrypoint sh -v "$PWD/deploy/.state/rescued:/rescued:ro" app -c 'mkdir -p storage/app/backups && cp -R /rescued/. storage/app/backups/ && php artisan platform:restore --disk=backups && php artisan platform:copy-files --back'
rm -f deploy/.state/current deploy/.state/previous
deploy/deploy.sh one
expect one "the whole platform comes back on an empty server from one backup file, in $((SECONDS - start)) seconds"
[[ "$(docker compose exec -T postgres psql -U sre -d sre -Atc "select count(*) from users where email = 'proof@example.test'")" == 1 ]] || { echo "FAILED: a person is missing after the restore"; exit 1; }
[[ "$(docker compose exec -T app cat storage/app/private/proof/one)" == "a private file" ]] || { echo "FAILED: a file is missing after the restore"; exit 1; }
curl -fsS http://127.0.0.1:8000/ | grep -q 'data-server-rendered' || { echo "FAILED: the restored site gives no page"; exit 1; }
if docker compose exec -T app php artisan platform:restore --disk=backups; then echo "FAILED: a restore went over a database with data"; exit 1; fi
echo "PROVED: a restore never goes over data that is there"
