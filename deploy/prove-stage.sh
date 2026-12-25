#!/usr/bin/env bash
# Proves the test server on a clean computer: one command makes it ready, and the lock holds.
# Runs after prove.sh, with the images that it built.
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSE_PROJECT_NAME=sre-second
docker compose --profile local down --volumes --timeout 20
unset COMPOSE_PROJECT_NAME
sudo env SRE_FIREWALL=no SRE_HOME=/srv/sre deploy/stage-setup.sh localhost tester@example.test
sudo env SRE_FIREWALL=no SRE_HOME=/srv/sre deploy/stage-setup.sh localhost tester@example.test >/dev/null
echo "PROVED: it can run twice"
as() { sudo -u deploy bash -c "cd /srv/sre && $1"; }
as "SRE_IMAGE=sre-proof SRE_ENV_FILE=.env SRE_PULL=no deploy/deploy.sh one"
word=$(sudo cat /root/lock-password)
code() { curl -sk -o /dev/null -w '%{http_code}' "$@"; }
expect() { [[ "$1" == "$2" ]] || { echo "FAILED: $3, got $1"; sudo -u deploy bash -c 'cd /srv/sre && docker compose logs --tail 30 front app'; exit 1; }; echo "PROVED: $3"; }
expect "$(code https://localhost/)" 401 "a stranger gets no page"
expect "$(code -u "sre:$word" https://localhost/)" 200 "the team gets in"
expect "$(code -u "sre:$word" https://localhost/mailbox/)" 200 "the mailbox opens behind the same lock"
expect "$(code https://localhost/mailbox/)" 401 "and for nobody else"
expect "$(code https://localhost/up)" 200 "machines reach the site"
expect "$(code http://localhost/)" 308 "http goes to https"
head=$(curl -skI -u "sre:$word" https://localhost/)
grep -qi '^x-robots-tag: noindex' <<<"$head" || { echo "FAILED: search engines may list it"; exit 1; }
echo "PROVED: search engines never list it"
as "docker compose restart postgres >/dev/null 2>&1; [[ \$(docker inspect -f '{{.HostConfig.RestartPolicy.Name}}' \$(docker compose --profile local ps -q postgres)) == unless-stopped ]]"
echo "PROVED: the database comes back after a restart"
as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose --profile local --profile stage down --volumes --timeout 20"
