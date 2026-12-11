# Working agreements for this repo

- **UI is part of "done".** Whenever a change adds or alters user-facing
  behavior, implement the matching UI (views, buttons, messages, states) in
  the same change — don't leave features reachable only via console or API.
- **No test files in the repo.** Write temporary tests to verify risky
  changes if useful, then delete them (`tests/`, `phpunit.xml` are
  gitignored). Never commit them.
- **`TODO.md` stays local** — it is gitignored; do not commit it.
- Verify changes before reporting done: `php -l` on touched PHP files and a
  smoke check (`php artisan serve` + curl, or `php artisan route:list`).
