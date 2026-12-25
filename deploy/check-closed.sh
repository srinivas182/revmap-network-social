#!/usr/bin/env bash
# Run this from another computer, never from the server itself. It looks at the server as a stranger does.
#   deploy/check-closed.sh <address of the server> <name of the site>
#   deploy/check-closed.sh 203.0.113.10 socialrealestate.ai
set -uo pipefail
server="${1:?Give the address of the server}"
site="${2:?Give the name of the site}"
wrong=0
say() { if [[ "$1" == good ]]; then echo "GOOD: $2"; else echo "OPEN: $2"; wrong=1; fi; }
reach() { timeout 4 bash -c "exec 3<>/dev/tcp/$1/$2" 2>/dev/null; }

for door in "5432 the database" "6379 Valkey" "25060 the managed database" "25061 managed Valkey" "3310 the virus check" "8000 the app without Cloudflare" "8080 the app without Cloudflare" "8090 the live line" "13714 the page maker" "8025 the mail catcher"; do
    if reach "$server" "${door%% *}"; then say bad "port ${door%% *}, ${door#* }"; else say good "port ${door%% *} is closed, ${door#* }"; fi
done

for port in 80 443; do
    if reach "$server" "$port"; then say bad "port $port answers without Cloudflare in front"; else say good "port $port answers only to Cloudflare"; fi
done

head=$(curl -sSI --max-time 10 "https://$site/" 2>&1 | tr -d '\r')
if grep -qi '^server: cloudflare' <<<"$head"; then say good "Cloudflare stands in front of $site"; else say bad "$site does not come from Cloudflare"; fi
if grep -qi '^strict-transport-security:' <<<"$head"; then say good "browsers only use https"; else say bad "the line that keeps browsers on https is missing"; fi
if curl -sSI --max-time 10 "http://$site/" | grep -qiE '^location: https://'; then say good "http goes to https"; else say bad "http does not go to https"; fi

[[ $wrong == 0 ]] && echo "Everything is closed." || { echo "Close what is OPEN, then run this again."; exit 1; }
