#!/usr/bin/env bash
# Proves the test server on a clean computer: one command makes it ready, and robots stay out.
# Runs after prove.sh, with the images that it built.
set -euo pipefail
cd "$(dirname "$0")/.."
export COMPOSE_PROJECT_NAME=sre-second
docker compose --profile local down --volumes --timeout 20
unset COMPOSE_PROJECT_NAME
# GitHub's own computers keep a program on 127.0.0.2:443, so this proof uses one address only.
sudo env STAGE_BIND=127.0.0.1: SRE_FIREWALL=no SRE_HOME=/srv/sre deploy/stage-setup.sh localhost tester@example.test
sudo env STAGE_BIND=127.0.0.1: SRE_FIREWALL=no SRE_HOME=/srv/sre deploy/stage-setup.sh localhost tester@example.test >/dev/null
echo "PROVED: it can run twice"
as() { sudo -u deploy bash -c "cd /srv/sre && $1"; }
as "SRE_IMAGE=sre-proof SRE_ENV_FILE=.env SRE_PULL=no deploy/deploy.sh one"
word=$(sudo cat /root/lock-password)
code() { curl -sk -o /dev/null -w '%{http_code}' "$@"; }
expect() { [[ "$1" == "$2" ]] || { echo "FAILED: $3, got $1"; sudo -u deploy bash -c 'cd /srv/sre && docker compose logs --tail 30 front app'; exit 1; }; echo "PROVED: $3"; }
expect "$(code https://localhost/)" 200 "every tester gets in"
expect "$(code -A 'Mozilla/5.0 (compatible; Googlebot/2.1)' https://localhost/)" 403 "Google gets no page"
expect "$(code -A 'GPTBot/1.2' https://localhost/)" 403 "an AI crawler gets no page"
expect "$(curl -sk -A Googlebot https://localhost/robots.txt | tail -2)" $'User-agent: *\nDisallow: /' "the file for robots says no to all"
expect "$(code -u "sre:$word" https://localhost/mailbox/)" 200 "the mailbox opens with its password"
expect "$(code https://localhost/mailbox/)" 401 "and not without"
expect "$(code https://localhost/up)" 200 "machines reach the site"
expect "$(code http://localhost/)" 308 "http goes to https"
head=$(curl -skI -u "sre:$word" https://localhost/)
grep -qi '^x-robots-tag: noindex' <<<"$head" || { echo "FAILED: search engines may list it"; exit 1; }
echo "PROVED: search engines never list it"
as "docker compose restart postgres >/dev/null 2>&1; [[ \$(docker inspect -f '{{.HostConfig.RestartPolicy.Name}}' \$(docker compose --profile local ps -q postgres)) == unless-stopped ]]"
echo "PROVED: the database comes back after a restart"
as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose --profile local --profile stage down --volumes --timeout 20"

# The same, on a server that already runs another project with its own web server and its own "app".
sudo rm -rf /srv/sre /root/lock-password
other=/tmp/neighbour && mkdir -p $other/sites
cat > $other/compose.yml <<'Y'
name: neighbour
services:
  edge:
    image: caddy:2.8-alpine
    ports: ["127.0.0.1:80:80", "127.0.0.1:443:443"]
    volumes: ["./Caddyfile:/etc/caddy/Caddyfile:ro", "./sites:/etc/caddy/sites:ro"]
    networks: [soldly]
  app:
    image: caddy:2.8-alpine
    command: ["caddy", "respond", "--listen", ":8000", "the other project"]
    networks: [soldly]
networks:
  soldly:
Y
printf '{\n\tlocal_certs\n}\nother.test {\n\treverse_proxy app:8000\n}\nhttp:// {\n\tredir https://{host}{uri} permanent\n}\n' > $other/Caddyfile
(cd $other && docker compose up -d --quiet-pull)
beside() { sudo env SRE_BESIDE=$other SRE_HOME=/srv/sre deploy/stage-setup.sh stage.test tester@example.test; }
if beside; then echo "FAILED: it went on before the other project was ready"; exit 1; fi
[[ ! -e /srv/sre ]] || { echo "FAILED: it changed something"; exit 1; }
echo "PROVED: it changes nothing until the other project is ready"
sed -i '4i import /etc/caddy/sites/*.caddy' $other/Caddyfile
(cd $other && docker compose up -d --force-recreate edge)
rules=$(sudo ufw status)
beside
beside >/dev/null
expect "$(sudo ufw status)" "$rules" "the firewall is as it was"
as "SRE_IMAGE=sre-proof SRE_PULL=no deploy/deploy.sh one"
word=$(sudo cat /root/lock-password)
at() { curl -sk --resolve stage.test:443:127.0.0.1 --resolve other.test:443:127.0.0.1 --resolve stage.test:80:127.0.0.1 --retry 5 --retry-all-errors "$@"; }
status() { at -o /dev/null -w '%{http_code}' "$@"; }
expect "$(at https://other.test/)" "the other project" "the other project still answers"
expect "$(status https://stage.test/)" 200 "beside it, every tester gets in"
expect "$(status -A 'Mozilla/5.0 (compatible; bingbot/2.0)' https://stage.test/)" 403 "beside it, Bing gets no page"
expect "$(status -u "sre:$word" https://stage.test/mailbox/)" 200 "beside it, the mailbox opens"
[[ "$(status http://stage.test/)" == 30[18] ]] || { echo "FAILED: http does not go to https"; exit 1; }
echo "PROVED: beside it, http goes to https"
page=$(at -u "sre:$word" https://stage.test/)
if ! grep -q 'https://stage.test' <<<"$page" || grep -q 'http://stage.test' <<<"$page"; then echo "FAILED: the page has links without https"; exit 1; fi
echo "PROVED: every link on the page is https"
# The same command that a person runs, in the real image: it makes photos, so it needs every part of PHP.
as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose exec -T app php artisan platform:samples"
expect "$(as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose exec -T postgres psql -U sre -d sre -tAc \"select count(*) from listing_media where status = 'ready'\"")" 269 "the sample homes have their photos"
expect "$(status https://stage.test/search)" 200 "the search opens with homes"
# An agency's CRM sends a file by FTP, to the real server, and only with its own password.
sudo env FTP_ADDRESS=127.0.0.1 SRE_IMAGE=sre-proof SRE_HOME=/srv/sre bash deploy/ftp-on.sh stage.test
tinker() { as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose exec -T app php artisan tinker --execute='$1'"; }
login=$(tinker '$one = App\Modules\Feeds\Connection::query()->create(["agency_id" => App\Modules\People\Agency::query()->value("id"), "crm" => "eagle", "code" => "PROVE1", "is_on" => true]); echo "in:prove1:".app(App\Modules\Feeds\Box::class)->open($one);' | grep -o 'in:prove1:[A-Za-z0-9]*' | cut -d: -f2-)
sleep 5
as 'docker compose --profile ftp ps -a ftp; docker compose --profile ftp logs --tail 40 ftp' | cut -c1-400
port=$(sudo sed -n 's/^FTP_PORT=//p' /srv/sre/.env)
printf '<propertyList></propertyList>' > /tmp/home.xml
if curl -sS --ftp-pasv -T /tmp/home.xml "ftp://prove1:wrong@127.0.0.1:$port/" 2>/dev/null; then echo "FAILED: a wrong password came in"; exit 1; fi
echo "PROVED: FTP refuses a wrong password"
curl -sS --ftp-pasv -T /tmp/home.xml "ftp://$login@127.0.0.1:$port/"
expect "$(as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose exec -T app sh -c 'cat storage/app/feeds-in/box/*/home.xml'")" '<propertyList></propertyList>' "a file sent by FTP lands in the folder of its agency"
if curl -sS --ftp-pasv "ftp://$login@127.0.0.1:$port/home.xml" -o /tmp/back.xml 2>/dev/null; then echo "FAILED: a file came back out"; exit 1; fi
echo "PROVED: nobody can take a file out again"
curl -sS --path-as-is --ftp-pasv -T /tmp/home.xml "ftp://$login@127.0.0.1:$port/%2e%2e/%2e%2e/out.xml" 2>/dev/null || true
expect "$(as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose exec -T app sh -c 'ls storage/app/feeds-in/out.xml storage/app/feeds-in/box/out.xml storage/app/out.xml 2>/dev/null | wc -l'" | tr -d ' ')" 0 "nobody can leave their folder"
expect "$(as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose --profile ftp exec -T ftp ls /app/storage/app" | tr -d '\r')" "feeds-in" "the FTP server sees the incoming files and nothing else"
if as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose --profile ftp exec -T ftp nc -z -w 3 postgres 5432" 2>/dev/null; then echo "FAILED: the FTP server reaches the database"; exit 1; fi
echo "PROVED: the FTP server cannot reach the database"
# Somebody is on the site while a new version comes.
touch /tmp/looking
( while [[ -e /tmp/looking ]]; do curl -sk --max-time 90 --resolve stage.test:443:127.0.0.1 -o /dev/null -w '%{http_code}\n' https://stage.test/prices || true; sleep 0.3; done > /tmp/seen ) &
as "SRE_IMAGE=sre-proof SRE_PULL=no deploy/deploy.sh two"
rm /tmp/looking && wait
echo "Pages opened during the deploy: $(sort /tmp/seen | uniq -c | tr -s ' \n' ' ')"
expect "$(grep -vc '^200$' /tmp/seen || true)" 0 "a visitor sees no error while a new version starts"
docker image prune -af >/dev/null
as "SRE_IMAGE=sre-proof SRE_PULL=no deploy/deploy.sh --undo"
expect "$(status -u "sre:$word" https://stage.test/)" 200 "undo works after the other project cleared the images"
echo "Memory in use:" && docker stats --no-stream --format '{{.Name}} {{.MemUsage}}'
as "SRE_VERSION=one SRE_IMAGE=sre-proof docker compose --profile local --profile stage --profile ftp down --volumes --timeout 20"
(cd $other && docker compose down --volumes)
