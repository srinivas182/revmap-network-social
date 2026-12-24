# Social Real Estate

New code for socialrealestate.ai. Website and Admin (Laravel + React), and the phone app (Expo).

| Folder | What it holds |
|---|---|
| `web/` | Website, Admin and API |
| `mobile/` | iPhone and Android app |
| `shared/` | Brand values used by both, and the fixed fields of the app API |
| `deploy/` | Put a version live, undo it, and prove both work |
| `docs/` | Setup, architecture and a note for each sprint |

## Start on your computer

With Docker:

```sh
cp web/.env.example web/.env
docker compose --profile local build
docker compose run --rm --no-deps app php artisan key:generate --show   # put it in web/.env as APP_KEY
docker compose run --rm --no-deps app php artisan platform:backup-key    # put it in web/.env
docker compose --profile local up -d
docker compose exec app php artisan migrate
docker compose exec app php artisan platform:staff you@example.com
```

Open http://localhost:8000/admin. Emails arrive at http://localhost:8025.

Without Docker, see [docs/setup.md](docs/setup.md).

## Before you open a pull request

```sh
cd web && composer check && npm run check
cd mobile && npm run check   # when the app or shared/ changed
```
