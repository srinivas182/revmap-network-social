#!/usr/bin/env bash
# Switches on SRE's FTP server, so an agency can let its CRM send homes. Run it once, as root:
#   bash /srv/sre/deploy/ftp-on.sh
# It may run again. Agencies get their own folder and password; nobody can read a file back.
# To give it a name of its own: bash ftp-on.sh ftp.socialrealestate.ai   (that name must lead straight to this server)
set -euo pipefail

home="${SRE_HOME:-/srv/sre}"
[[ $EUID == 0 ]] || { echo "Run this as root."; exit 1; }
cd "$home"
version=$(cat deploy/.state/current)
value() { sed -n "s/^$1=//p" .env | tail -1 | tr -d '"'; }
put() { sed -i "/^$1=/d" .env; printf '%s=%s\n' "$1" "$2" >> .env; }
name="${1:-$(value APP_URL | sed 's#^https\?://##; s#/.*##')}"
[[ "$name" =~ ^[a-z0-9.-]+$ ]] || { echo "That name is not valid."; exit 1; }
taken() { [[ -n "$(ss -Hltn "sport = :$1")" ]]; }

# An answer from an earlier run stays, so the details that agencies already typed keep working.
ftp=$(value FTP_PORT)
sftp=$(value SFTP_PORT)
if [[ -z "$ftp" ]]; then ftp=21; if taken 21; then ftp=2121; fi; fi
if [[ -z "$sftp" ]]; then sftp=22; if taken 22; then sftp=2022; fi; fi
[[ $(value FEEDS_DOOR_KEY | wc -c) -gt 32 ]] || put FEEDS_DOOR_KEY "$(openssl rand -hex 24)"
put FTP_PORT "$ftp"
put SFTP_PORT "$sftp"
address="${FTP_ADDRESS:-$(value SERVER_ADDRESS)}"
[[ -n "$address" ]] || address=$(curl -fsS --max-time 5 https://api.ipify.org)
put FTP_PUBLIC_IP "$address"
chown deploy:deploy .env && chmod 600 .env

if command -v ufw >/dev/null && ufw status | grep -q '^Status: active'; then
    ufw allow "$ftp/tcp" >/dev/null && ufw allow "$sftp/tcp" >/dev/null && ufw allow 50000:50100/tcp >/dev/null
fi

# The server may give any of these ports to one of its own calls out. Then FTP could not start. So we keep them free, beside what is kept already.
kept=$(cat /proc/sys/net/ipv4/ip_local_reserved_ports 2>/dev/null || true)
if [[ -e /proc/sys/net/ipv4/ip_local_reserved_ports && ",$kept," != *,50000-50100,* ]]; then
    echo "net.ipv4.ip_local_reserved_ports = ${kept:+$kept,}50000-50100" > /etc/sysctl.d/60-sre-ftp.conf
    sysctl -q -p /etc/sysctl.d/60-sre-ftp.conf || true
fi

run() { sudo -u deploy env SRE_VERSION="$version" SRE_IMAGE="${SRE_IMAGE:-$(value SRE_IMAGE)}" SRE_ENV_FILE=.env docker compose --profile ftp "$@"; }
# The app reads its new key only when it starts.
run up --detach --no-build --wait app >/dev/null
# The FTP server gets this one folder and no other, so it must be there first.
run exec -T app mkdir -p storage/app/feeds-in
# It keeps the keys that prove who it is in a place of its own. Docker gives an empty place back to
# its first owner at every start, so a file goes in first.
run run --rm --no-deps --user 0 --cap-add CHOWN --cap-add DAC_OVERRIDE --cap-add FOWNER --entrypoint sh ftp -c 'touch /var/lib/sftpgo/.kept && chown -R 33:33 /var/lib/sftpgo'
run up --detach --no-deps ftp >/dev/null
# Docker holds the port open for a program that already stopped, so only its greeting counts.
for try in $(seq 20); do
    greeting=$(timeout 3 bash -c "exec 3<>/dev/tcp/127.0.0.1/$ftp && head -c 3 <&3" 2>/dev/null || true)
    # It must still stand a moment later: one that keeps falling over greets too.
    if [[ "$greeting" == 220 ]]; then sleep 4; [[ "$(docker inspect -f '{{.RestartCount}}' "$(run ps -aq ftp)")" == 0 ]] && break; fi
    [[ $try != 20 ]] || { echo "The FTP server did not start:"; run logs --tail 20 ftp; exit 1; }
    sleep 1
done
run exec -T app php artisan feeds:server "$name" "$ftp" "$sftp"
cat <<DONE

Ready. Server $name, port $ftp for FTP and $sftp for SFTP.
If DigitalOcean has a firewall in front of this server (Networking, Firewalls), open there too: $ftp, $sftp and 50000 to 50100, all TCP.
DONE
