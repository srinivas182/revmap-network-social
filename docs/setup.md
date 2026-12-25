# Setup

## Without Docker

PHP 8.3 or newer (pgsql, redis, intl, sodium), Node 22, PostgreSQL 16 with its client tools, and Valkey or Redis.

```sh
cd web
composer install && npm ci
cp .env.example .env            # set DB_HOST, REDIS_HOST and INERTIA_SSR_URL to 127.0.0.1
php artisan key:generate
php artisan platform:backup-key # put the line in .env
php artisan migrate
php artisan platform:staff you@example.com
npm run build && php artisan serve
```

Email: set `MAIL_MAILER` to a mail catcher such as Mailpit, or switch Brevo on in Admin. Also run `php artisan queue:work --queue=default,search,events,feeds,photos`, `php artisan schedule:work` and `php artisan inertia:start-ssr`. Tests use a second database called `sre_test`.

## Fonts and photos

Silka is a paid font. While this repository is public, copy these files into `web/public/fonts/silka/` yourself: `silka-regular-webfont.woff2`, `silka-medium-webfont.woff2`, `silka-semibold-webfont.woff2`, `silka-bold-webfont.woff2`. Without them the site uses the computer's own font. The people photo `web/public/brand/hero.webp` is kept out in the same way; without it the background is plain.

The phone app takes the same fonts as `.ttf` files: see `mobile/README.md`.

## Test server

One DigitalOcean droplet runs everything: the site, the database, a mailbox and https. Steps:

1. **Droplet:** Ubuntu 24.04, Sydney, Basic, 8 GB and 4 processors, sign in with an SSH key, backups on. In Networking, a firewall that lets in 22 (only from your own address when it does not change), 80 and 443.
2. **Name:** an A record `stage` for socialrealestate.ai with the address of the droplet. Not through Cloudflare's orange cloud.
3. **Server**, as root, once the name works:
   ```sh
   git clone https://github.com/srinivas182/revmap-network-social.git /root/sre
   bash /root/sre/deploy/stage-setup.sh stage.socialrealestate.ai you@example.com,agent@example.com
   ```
   It prints two variables and one secret for GitHub. The emails are test accounts.
4. **GitHub**, Settings, Secrets and variables, Actions: put them in. Then Actions, Deploy to the test server, Run workflow.
5. **First person of HQ**, as root: `cd /srv/sre && docker compose exec app php artisan platform:staff you@example.com`
6. Open the address. User `sre`, password in `/root/lock-password`. Emails of this server are at `/mailbox/`, and never go to real people until Brevo is switched on.

After that, every change merged to `main` goes to the test server by itself. To undo: `cd /srv/sre && deploy/deploy.sh --undo`. `deploy/prove-stage.sh` proves these steps on a clean computer with each change.

Never put real details of members on this server.

**The live server** is another one, with a managed database, Cloudflare and no test code: [launch.md](launch.md) and [security.md](security.md).

**Test accounts.** With `SRE_TEST_CODE=true` and `SRE_TEST_ACCOUNTS=one@example.com,two@example.com`, those accounts sign in with 123456 instead of a code by email or text. Staff still type their password or the code from their app. Everyone knows this code, so put real details of nobody on that server. A server with `APP_ENV=production`, or with the address of the live site, does not start while it is on.

Security of the live server: [security.md](security.md).

## Backups

- Every 10 minutes, which HQ can change. A restore test runs every Sunday at 4 am.
- What to do when something is lost: [recovery.md](recovery.md).
- Set `BACKUP_DISKS=backups,backups-offsite` and `BACKUP_FILES_DISK=backups-offsite` so a second copy goes to another provider.
- The restore test needs a database user that may create a database.
- **Keep `BACKUP_KEY` and `APP_KEY` in a password manager.** Without the first, no backup opens. Without the second, saved service keys cannot be read.
