#!/usr/bin/env bash
# Makes a new, empty Ubuntu server ready to be the test server. Run it once, as root:
#   bash stage-setup.sh stage.socialrealestate.ai one@example.com,two@example.com
# The emails are test accounts: they sign in with 123456. It may run again; it keeps every key it made.
#
# Beside Soldly, on one server: put SRE_BESIDE=/opt/soldly in front. Then Soldly's web server keeps the
# ports and passes our address on, and the firewall and the spare memory stay as they are.
set -euo pipefail

domain="${1:?Give the address, such as stage.socialrealestate.ai}"
accounts="${2:-}"
repo="${SRE_REPO:-srinivas182/revmap-network-social}"
home="${SRE_HOME:-/srv/sre}"
beside="${SRE_BESIDE:-}"
[[ $EUID == 0 ]] || { echo "Run this as root."; exit 1; }
[[ "$domain" =~ ^[a-z0-9.-]+$ ]] || { echo "That address is not valid."; exit 1; }
case "$domain" in socialrealestate.ai | www.socialrealestate.ai) echo "This is for a test server, never for the live address."; exit 1 ;; esac
random() { openssl rand -hex "$1"; }
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [[ -n "$beside" ]]; then
    edge=$(cd "$beside" && docker compose -f compose.yml ps -q edge)
    [[ -n "$edge" ]] || { echo "The web server of $beside is not running."; exit 1; }
    docker exec "$edge" sh -c 'grep -q "^import /etc/caddy/sites/" /etc/caddy/Caddyfile && test -d /etc/caddy/sites' || {
        echo "The project in $beside cannot pass on an address yet. It needs its small change first: see docs/setup.md. Nothing was changed."
        exit 1
    }
    network=$(docker inspect -f '{{range $name, $_ := .NetworkSettings.Networks}}{{println $name}}{{end}}' "$edge" | head -1)
    SRE_FIREWALL=no
fi

echo "1 of 5  Docker"
command -v docker >/dev/null || curl -fsSL https://get.docker.com | sh >/dev/null
docker compose version >/dev/null

echo "2 of 5  The user 'deploy', and its key for GitHub"
id deploy >/dev/null 2>&1 || useradd --create-home --shell /bin/bash deploy
usermod -aG docker deploy
install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
if [[ ! -f /root/github-key.pub ]]; then
    ssh-keygen -q -t ed25519 -N '' -C github-deploy -f /root/github-key
    cat /root/github-key.pub >> /home/deploy/.ssh/authorized_keys
    chown deploy:deploy /home/deploy/.ssh/authorized_keys && chmod 600 /home/deploy/.ssh/authorized_keys
fi

echo "3 of 5  Firewall, and 4 GB of spare memory"
if [[ "${SRE_FIREWALL:-yes}" == yes ]]; then
    ufw allow 22/tcp >/dev/null && ufw allow 80/tcp >/dev/null && ufw allow 443/tcp >/dev/null && ufw --force enable >/dev/null
    if [[ -z "$(swapon --show)" ]]; then fallocate -l 4G /swap && chmod 600 /swap && mkswap /swap >/dev/null && swapon /swap && echo '/swap none swap sw 0 0' >> /etc/fstab; fi
fi

echo "4 of 5  Settings, with new keys"
install -d -o deploy -g deploy "$home" "$home/deploy" "$home/deploy/.state"
for file in compose.yaml deploy/beside.yaml deploy/deploy.sh deploy/stage.Caddyfile deploy/ftp.json deploy/ftp-on.sh; do
    if [[ -f "$here/../$file" && "$(cd "$here/.." && pwd)" != "$home" ]]; then install -o deploy -g deploy -m "$([[ $file == *.sh ]] && echo 755 || echo 644)" "$here/../$file" "$home/$file"; fi
done
if [[ ! -f "$home/.env" ]]; then
    umask 077
    cat > "$home/.env" <<SETTINGS
APP_NAME="Social Real Estate"
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://$domain
APP_KEY=base64:$(openssl rand -base64 32)
BACKUP_KEY=$(openssl rand -base64 32)
BACKUP_DISKS=backups
LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=info
BCRYPT_ROUNDS=12
TRUSTED_PROXIES=172.16.0.0/12,192.168.0.0/16
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=sre
DB_USERNAME=sre
DB_PASSWORD=$(random 20)
REDIS_CLIENT=phpredis
REDIS_HOST=valkey
REDIS_PORT=6379
CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=reverb
REVERB_APP_KEY=$(random 20)
REVERB_APP_SECRET=$(random 20)
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_FROM_ADDRESS=stage@socialrealestate.ai
MAIL_FROM_NAME="Social Real Estate"
MAIL_WEBROOT=/mailbox/
INERTIA_SSR_ENABLED=true
INERTIA_SSR_URL=http://ssr:13714
SRE_VIRUS_CHECK=virus:3310
SRE_TEST_CODE=true
SRE_TEST_ACCOUNTS=$accounts
SRE_IMAGE=ghcr.io/$repo
SRE_ENV_FILE=.env
STAGE_DOMAIN=${beside:+http://}$domain
STAGE_BIND=${STAGE_BIND:-}
SERVER_ADDRESS=$(curl -fsS --max-time 5 https://api.ipify.org || true)
SETTINGS
    if [[ -n "$beside" ]]; then
        printf '%s\n' "COMPOSE_FILE=compose.yaml:deploy/beside.yaml" "SRE_NEIGHBOUR_NETWORK=$network" "SRE_EVENT_WORKERS=1" >> "$home/.env"
    fi
    umask 022
    chown deploy:deploy "$home/.env" && chmod 600 "$home/.env"
fi
if [[ ! -f "$home/deploy/.state/door" ]]; then
    word=$(random 8)
    echo "sre $(docker run --rm caddy:2-alpine caddy hash-password --plaintext "$word")" > "$home/deploy/.state/door"
    printf '%s\n' "$word" > /root/lock-password && chmod 600 /root/lock-password
    chown deploy:deploy "$home/deploy/.state/door"
fi

echo "5 of 5  Database, memory, mailbox and https"
cd "$home"
for try in 1 2 3 4; do
    if sudo -u deploy docker compose --profile local --profile stage up --detach --no-build --wait postgres valkey mailpit front >/dev/null; then break; fi
    if [[ $try == 4 ]]; then
        echo "It did not start. When a port is in use, this program holds it. Stop it, then run this again:"
        ss -ltnp '( sport = :80 or sport = :443 )'
        exit 1
    fi
    echo "Trying again in 15 seconds."
    sleep 15
done

if [[ -n "$beside" ]]; then
    printf '# Social Real Estate, test server. Made by its stage-setup.sh.\n%s {\n\treverse_proxy sre-front:80\n}\n' "$domain" > "$beside/sites/sre.caddy"
    chmod 644 "$beside/sites/sre.caddy"
    # A mistake here must never stop the other project: try it first, and take it away when it is wrong.
    if ! docker exec "$edge" caddy validate --config /etc/caddy/Caddyfile >/dev/null 2>/tmp/sre-edge.log || ! docker exec "$edge" caddy reload --config /etc/caddy/Caddyfile >/dev/null 2>>/tmp/sre-edge.log; then
        rm -f "$beside/sites/sre.caddy"
        echo "The other web server did not take our address, so it was taken away again. The other project runs as before."
        tail -5 /tmp/sre-edge.log
        exit 1
    fi
fi

address=$(curl -fsS --max-time 5 https://api.ipify.org || hostname -I | awk '{print $1}')
cat <<DONE

Ready. Now in GitHub: Settings, Secrets and variables, Actions.

  Variable  TEST_SERVER              $address
  Variable  TEST_SERVER_FINGERPRINT  $address $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)
  Secret    TEST_SERVER_KEY          show it with: cat /root/github-key
                                     then remove it: rm /root/github-key

Everyone can open https://$domain. Its emails are at /mailbox/: user sre, password in /root/lock-password
Keep that password, APP_KEY and BACKUP_KEY (both in $home/.env) in a password manager. Never send them in a chat.
DONE
