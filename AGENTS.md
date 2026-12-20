# Working agreements for this repo

- **UI is part of "done".** Whenever a change adds or alters user-facing
  behavior, implement the matching UI (views, buttons, messages, states) in
  the same change — don't leave features reachable only via console or API.
- **No test files in the repo.** Write temporary tests to verify risky
  changes if useful, then delete them (`tests/`, `phpunit.xml` are
  gitignored). Never commit them.
- **`TODO.md` stays local** — it is gitignored; do not commit it.
- **No frontend build step.** CSS is hand-maintained in `public/app.css` and
  `public/storefront.css`; the `?v=` cache-bust is `filemtime()`-derived in the
  layouts — never hand-edit version strings, and don't add Vite/Tailwind
  (deploy target is shared hosting without Node). `welcome.blade.php`'s
  `@vite` is dead skeleton code — no route renders it.
- **Blade views are Prettier-formatted.** Run `npm run format:views` after
  editing any `.blade.php` file (devDependency `prettier-plugin-blade`,
  Node is dev-machine only — the server never builds assets).
- Verify changes before reporting done: `php -l` on touched PHP files and a
  smoke check (`php artisan serve` + curl, or `php artisan route:list`).
