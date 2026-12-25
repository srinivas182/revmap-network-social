# When something is lost

Targets: less than 15 minutes of work lost, and everything back within 4 hours.

## What is kept

| What | How often | Where |
|---|---|---|
| Database | Every 10 minutes, encrypted. HQ can change this | `BACKUP_DISKS`: this server and a second provider |
| Photos and private files | Every 10 minutes the new ones, every night a full round | `BACKUP_FILES_DISK`: a second provider |
| Who is signed in, work in line | Not kept | People sign in again. Feeds and photos start again by themselves |

A backup never takes more than a tenth of the time. With 5 million homes one took 98 seconds, so the next came after 16 minutes. From there on, use a database that follows the first one (below).

**Keep `APP_KEY` and `BACKUP_KEY` in a password manager. Without them no backup can be opened, by anyone.**

## The server is gone

1. A new server with Docker, and a new, empty PostgreSQL 16 and Valkey.
2. The settings file with the same `APP_KEY` and `BACKUP_KEY`, and the new addresses.
3. `docker compose run --rm app php artisan platform:restore` takes the newest backup from the last place in `BACKUP_DISKS`. It refuses a database that has anything in it.
4. `docker compose run --rm app php artisan platform:copy-files --back`
5. `deploy/deploy.sh <version>`, then point the address of the site at the new server.
6. Look at Platform health, one search, one photo and one sign-in.

The check "deploy-proof" does steps 1 to 5 for every change: it throws the first server away and builds a second one from the backup.

## Only the database is gone

- **Managed database** (DigitalOcean, AWS): switch on its standby, and go back to a minute with its own point-in-time recovery. Nobody may follow it from outside, so our backup is the copy at another provider.
- **Our own PostgreSQL**: `deploy/standby.sh` makes a second one that follows the first, and `take-over` makes it the first. Turn the old one off before that.

## Practice, every 90 days

```bash
deploy/drill-standby.sh standby.json "Name of the server"
php artisan platform:restore --place="Name of the server" --out=restore.json   # with DB_DATABASE on an empty one
php artisan platform:trial-save standby.json
```

HQ sees the results under Speed and drills.

## Speed

```bash
createdb sre_load && DB_DATABASE=sre_load php artisan migrate --force
DB_DATABASE=sre_load php artisan platform:load-make --homes=5000000
DB_DATABASE=sre_load php artisan platform:load-test --place="Name of the server" --out=speed.json   # the workers must run on it too
node deploy/visitors.mjs https://test.example --people=400 --minutes=5 --homes=5000000 --place="Name of the server" --out=visitors.json
```

It only works on a database whose name ends in `_load`, and never on the real site.

Database settings used for 8 GB of memory: `shared_buffers=2GB`, `effective_cache_size=5GB`, `work_mem=32MB`, `random_page_cost=1.1`, `max_wal_size=8GB`. Set `DB_KEEP_OPEN=true` and `REDIS_PERSISTENT=true` in production, and count one database connection for each web and worker process.
