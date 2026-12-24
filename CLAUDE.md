# Rules for this repository

- New code only. The old site is a reference for look and behaviour.
- One module per folder. Reach another module only through its `Contracts`, or by an event.
- The look is locked: use `resources/js/ui` and the brand values. Mobile first, 44px targets, plain words.
- New features start Off behind a switch.
- No keys, customer data, Silka font files or listing photos while the repository is public.
- Database changes only add. Removing waits for a later release.
- Before a pull request: `cd web && composer check && npm run check`. Merge only when the checks are green.
