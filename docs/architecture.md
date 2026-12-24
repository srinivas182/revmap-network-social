# Architecture

One Laravel application made of separate modules. Simple to run, and a module can become its own service later if it must.

## Modules

`web/app/Modules/<Name>` holds everything for one part: pages, rules, tables, tests. `web/app/Platform` holds what every module shares.

- Add one with `php artisan make:module Inspections`. It is found by its folder; no list to edit.
- Remove one by deleting its folder.
- A module may use another only through that module's `Contracts` folder. `tests/Unit/ModuleRulesTest.php` fails if this is broken.
- To tell others that something happened, record an event with `EventRecorder`. It is saved with the change itself. Each listener runs in the background and is retried alone. A listener is delivered to at most once per event after it succeeds.

## Switches

Every module that is not core has a switch in Admin: Off, SRE team, Pilot agencies, Everyone. New modules start Off. Changes apply at once and need a reason.

## Settings, keys and history

- Values that Admin may change are declared in the module's `settings()`.
- Outside services are declared in `Integrations/Catalogue.php`. Keys are encrypted with `APP_KEY`, never sent back to a page and never logged. A service can be switched on only after its test passes.
- `audit_log` refuses changes and deletes in the database itself.

## Screens

React through Inertia, made on the server first so Google and AI search can read them. Brand values live in `shared/brand/tokens.json`; run `npm run brand` after an approved change. Build screens from `resources/js/ui`; see them all at `/admin/design-guide`.

## Database changes

Only add in one release. Remove in a later one. The version before must keep working, because an undo does not reverse the database.

## Decisions

| Decision | Why |
|---|---|
| PostgreSQL 16 | Strong rules in the database, map search, and online copies for backups |
| Valkey | Cache, queues, sessions and request counts, with an open licence |
| FrankenPHP | One container instead of a web server plus PHP |
| Own charts, no chart library | Small pages, keyboard and table view built in, exact brand look |
| Encrypted backups made by the app | Can be restored anywhere, at any provider |
