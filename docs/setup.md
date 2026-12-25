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

1. An Ubuntu server in Sydney with Docker, and a user called `deploy` who may use Docker.
2. Put the settings in `/srv/sre/.env`, readable only by `deploy`. Set `APP_ENV=staging` (the live server: `production`), `SESSION_SECURE_COOKIE=true`, `APP_DEBUG=false`, `APP_URL`, `TRUSTED_PROXIES`, the database and Valkey addresses, `BACKUP_KEY`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` (make both with `openssl rand -hex 20`) and the backup storage details.
3. Let the server read images: `docker login ghcr.io`.
4. In GitHub, add the variables `TEST_SERVER` and `TEST_SERVER_FINGERPRINT` (from `ssh-keyscan`), and the secret `TEST_SERVER_KEY`.

After that, every change merged to `main` goes to the test server by itself once the checks pass. To undo: `cd /srv/sre && SRE_IMAGE=ghcr.io/<owner>/<repo> SRE_ENV_FILE=.env deploy/deploy.sh --undo`.

**Test accounts.** With `SRE_TEST_CODE=true` and `SRE_TEST_ACCOUNTS=one@example.com,two@example.com`, those accounts sign in with 123456 instead of a code by email or text. Staff still type their password or the code from their app. Everyone knows this code, so put real details of nobody on that server. A server with `APP_ENV=production`, or with the address of the live site, does not start while it is on.

Security of the live server: [security.md](security.md).

## Backups

- Every 10 minutes, which HQ can change. A restore test runs every Sunday at 4 am.
- What to do when something is lost: [recovery.md](recovery.md).
- Set `BACKUP_DISKS=backups,backups-offsite` and `BACKUP_FILES_DISK=backups-offsite` so a second copy goes to another provider.
- The restore test needs a database user that may create a database.
- **Keep `BACKUP_KEY` and `APP_KEY` in a password manager.** Without the first, no backup opens. Without the second, saved service keys cannot be read.
