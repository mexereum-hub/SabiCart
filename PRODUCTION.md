# SabiCart — Production Go-Live Checklist

This build runs in **live mode**. The code already requires a Paystack **live** secret key
(`sk_live_…`), verifies live (`domain === 'live'`) charges, and rejects test keys on the
`/setup` page and in the platform webhook. **The code is ready; the remaining work is
account, hosting, mail, security and legal tasks that only the operator can do.**

Work top to bottom. Do **not** accept a live payment until every item in sections A–L is
checked and the staged verification in section K passes.

---

## cPanel deployment walkthrough (exact steps)

Follow this first if you are deploying on cPanel/shared hosting. It maps to sections A–C and G.

1. **Upload the app outside the web root.** In **File Manager**, upload the whole `saas-php`
   folder **including `vendor/`** to `/home/CPANEL_USER/saas-php` (zip it first, upload, then
   **Extract**). Do **not** put it inside `public_html`. Building `vendor/` on the host is often
   impossible on shared hosting — the safest path is to run
   `composer install --no-dev --optimize-autoloader` on your own machine and upload `vendor/` too.
2. **Point a domain/subdomain at `public/`.** cPanel → **Domains** → create your
   domain/subdomain and set its **Document Root** to `/home/CPANEL_USER/saas-php/public`.
   (For a subdomain cPanel defaults to `public_html/sub` — change it.)
3. **Select PHP 8.4.** cPanel → **MultiPHP Manager** (or **Select PHP Version**) → choose **8.4**
   for your domain. In **Extensions**, enable `pdo_mysql`, `openssl`, `curl`, `mbstring`,
   `fileinfo`, `tokenizer`, `xml`, `json`, `zip`. The **CLI** PHP used by the cron job must also
   be 8.4 (set it in MultiPHP Manager / PHP Selector for the account).
4. **Create the database.** cPanel → **MySQL Databases** → create a DB and a user, then **Add
   User To Database** with **ALL PRIVILEGES**. cPanel prefixes the names, e.g. DB
   `cpuser_sabicart`, user `cpuser_sabi`. Save the password.
5. **Create `.env`.** In File Manager turn on **Show Hidden Files**. Copy `.env.example` to
   `.env` and edit at least: `APP_URL=https://your-domain`, `DB_DATABASE=cpuser_sabicart`,
   `DB_USERNAME=cpuser_sabi`, `DB_PASSWORD=…`, `APP_ENV=production`, `APP_DEBUG=false`,
   `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`. Set file permissions to **600**.
6. **Generate `APP_KEY` and create the tables — automatic.** You do **not** need Terminal/SSH.
   The first time you open `/setup` the app writes `APP_KEY` to `.env` and runs the database
   migrations by itself. It also creates `.env` from `.env.example` if the file is missing.
   (If you *do* have Terminal and prefer the manual route, `php artisan key:generate` and
   `php artisan migrate --force` are optional — the browser flow does the same thing.)
   After the first page load, **back up the `APP_KEY` value now in `.env`** in a secrets vault.
7. **Permissions.** `storage/` and `bootstrap/cache/` writable (dirs **755**, files **644**).
8. **Force HTTPS.** cPanel → **SSL/TLS Status** → **Run AutoSSL**, then enable
   **Force HTTPS Redirect** for the domain (cPanel → Domains).
9. **Open the setup page.** Visit `https://your-domain/setup` (works only until the first admin
   exists) and enter your **live** Paystack and Meta credentials.
10. **Add the cron job.** cPanel → **Cron Jobs** → every minute:
    `/usr/local/bin/php /home/CPANEL_USER/saas-php/artisan schedule:run >> /dev/null 2>&1`
    (if `/usr/local/bin/php` is the wrong version, use the 8.4 binary, typically
    `/opt/cpanel/ea-php84/root/usr/bin/php`).
11. **Confirm isolation.** From the internet, `https://your-domain/.env`, a file under
    `storage/`, and `/vendor/…` must all return **404/403** — not downloadable.

> cPanel notes: DB/user names are always prefixed with your cPanel account name; keep `vendor/`
> inside the uploaded folder since the document root is `public/`; never link
> `public/storage` into the private `storage/` directory.

---

## A. Hosting, domain and TLS

- [ ] Choose cPanel-style hosting with **PHP 8.4+**, PDO MySQL, OpenSSL, cURL, mbstring,
      fileinfo, tokenizer, XML, JSON, zip, and cPanel Cron Jobs. Verify both the **web** PHP
      version and the **CLI** PHP version (`php -v`) — they can differ.
- [ ] Point a dedicated domain or subdomain's **document root to the app's `public/`
      directory**. Never point it at the project root.
- [ ] Install a valid TLS certificate and force HTTPS (redirect all `http://` to `https://`).
- [ ] Confirm the server can make **outbound HTTPS** requests to `api.paystack.co` and
      `graph.facebook.com`.
- [ ] Make `storage/` and `bootstrap/cache/` writable by the web user.
- [ ] Confirm `.env`, `storage/`, `vendor/`, `database/` and uploaded files are **outside** the
      web root; there is no symlink from `public/` into private storage.
- [ ] From the public internet, verify `.env` and a sample private file return **404/403**.

## B. Application environment and hardening (`.env`)

- [ ] Copy `.env.example` to `.env` and fill in `APP_URL`, DB credentials and mail settings.
- [ ] Set and confirm:
      `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`,
      `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `SESSION_DRIVER=database`,
      `CACHE_STORE=database`, `QUEUE_CONNECTION=database`,
      `LOG_CHANNEL=single`, `LOG_LEVEL=warning`, `FILESYSTEM_DISK=local`.
- [ ] `APP_KEY` is generated automatically on the first page load; **back it up** from `.env`
      into a secrets vault. Changing/losing `APP_KEY` makes encrypted provider credentials and
      download links unreadable.
- [ ] Confirm `.env` is not world-readable and is excluded from version control and any web
      server static serving.
- [ ] Confirm there is no leftover `PAYSTACK_PLATFORM_TEST_KEY` and no duplicate `MAIL_MAILER`
      keys.
- [ ] Build `vendor/` on your own machine with `composer install --no-dev --optimize-autoloader`
      and upload it (no Composer needed on the host). If you *do* have Terminal, clear caches with
      `php artisan config:clear && php artisan route:clear && php artisan view:clear`.
- [ ] Migrations run automatically on the first `/setup` load — no command required. If you ever
      drop the database, delete `storage/framework/installed` so the tables are recreated on the
      next request.
- [ ] Set `POLICY_PREVIEW=true` and the `POLICY_*` values (operator, contact email, address,
      jurisdiction, updated date) so the Privacy, Terms and Data Deletion pages are public and
      ready for Meta app review.

## C. Database

- [ ] Create a dedicated MySQL 8 / MariaDB database and a least-privilege user (no `DROP`/`GRANT`
      after setup if your flow allows).
- [ ] Use InnoDB and confirm a working `utf8mb4` collation.
- [ ] Verify the migration created the cache, sessions, jobs and store/platform tables.
- [ ] Confirm the DB user in `.env` matches and the app boots without a DB error.

## D. Paystack (live)

- [ ] Complete Paystack business/KYC activation so **live** mode is enabled.
- [ ] Create a **live** secret key (`sk_live_…`) and set it as
      `PAYSTACK_PLATFORM_SECRET_KEY` (via `/setup` or `.env`).
- [ ] In the Paystack dashboard, add the live **webhook URL**
      `https://YOUR-DOMAIN/webhooks/platform`.
- [ ] Set `PAYSTACK_PLATFORM_WEBHOOK_SECRET` to the signing secret (`whsec_…`) if Paystack
      issues one. The app accepts the current `Paystack-Signature` header (HMAC-SHA512 over
      `time.body`, 300s tolerance) and falls back to the legacy `x-paystack-signature`
      (HMAC over the body with the live key).
- [ ] Create the live **plans** (monthly, 3-month, 6-month, yearly). In the admin dashboard
      add each plan using the **exact live plan code**, currency and amount in subunits.
      Paystack charges the plan price, so a mismatch between the code and the dashboard amount
      fails verification.
- [ ] Decide and document your **settlement workflow**: the app splits each store's
      paid orders into outstanding vs settled balances, and the operator records every
      offline payout on `/admin/settlements` with its bank/transfer reference — the
      batch links the exact orders it covered. There is still no automated payout.
- [ ] Confirm the single live key collects **both** subscriptions and customer orders.

## E. Meta / WhatsApp

- [ ] Create a Meta Business app and complete **business verification**.
- [ ] Add the WhatsApp product and obtain `META_APP_SECRET`, and choose a long random
      `META_VERIFY_TOKEN`. Set `META_API_VERSION` (e.g. `v24.0`).
- [ ] In the Meta app configure the callback `https://YOUR-DOMAIN/webhooks/whatsapp`, enter the
      verify token, and subscribe to the **`messages`** field.
- [ ] For **each merchant store**, obtain its WhatsApp phone-number ID and an app-authorized
      access token, and subscribe/authorize that WABA to the app. Use a phone number/sender that
      is **not** already registered to another app.
- [ ] (Optional) To also deliver merchant activation codes via WhatsApp, set
      `PLATFORM_WHATSAPP_PHONE_ID` and `PLATFORM_WHATSAPP_TOKEN` to a platform-owned sender
      authorized to this app. If left blank, codes are emailed only.
- [ ] Confirm opt-in, message templates and the 24-hour customer-service window rules; the app
      uses a conservative 23-hour window before marking free-form messages expired.
- [ ] Send a test inbound message and confirm it lands in `webhook_events` and is processed.

## F. Outbound mail

- [ ] Configure a real SMTP provider (host, port, username, password, from address) in `.env`.
- [ ] Set `MAIL_FROM_ADDRESS` to a domain you control and publish **SPF, DKIM and DMARC**.
- [ ] Send a live test of each transactional email: activation code, welcome email, and the
      7/3/1-day renewal reminders.

## G. Scheduler and worker

- [ ] Add the cPanel cron job to run **every minute** (substitute your real PHP CLI and path):
      `* * * * * /usr/local/bin/php /home/CPANEL_USER/path/to/saas-php/artisan schedule:run >> /dev/null 2>&1`
- [ ] Confirm the scheduler triggers the worker that processes `webhook_events`, initializes
      checkouts and sends outbound messages (and the daily subscription reconciliation sweep).
- [ ] Confirm jobs do not overlap and monitor the admin **failed webhooks** list.
- [ ] Know the worker's per-run limits (2 webhook events, 2 checkout inits, 4 outbound messages)
      and watch for backlog on shared hosting.
- [ ] Digital product uploads are versioned by their stored file path: new orders receive the
      current upload, and customers keep the version recorded on their order. Replacing a file
      affects new purchases only; previous buyers do not receive updates automatically. Removing
      a file does not revoke downloads for paid orders. The scheduled
      `store:prune-digital-files` command removes only files not referenced by a current product
      or an order that is not cancelled/refunded; preview manually with
      `php artisan store:prune-digital-files --dry-run`.
- [ ] Optional async mode: set `WORKER_QUEUE_ENABLED=true`, keep
      `QUEUE_CONNECTION=database`, then add a second every-minute cron job to drain the worker
      queue (replace the PHP binary and app path):
      `* * * * * /usr/local/bin/php /home/CPANEL_USER/path/to/saas-php/artisan queue:work database --queue=store-worker --stop-when-empty --timeout=150 --tries=1 >> /dev/null 2>&1`
      The scheduler queues one unique worker job per tick, and valid webhooks wake it immediately.
      Keep `DB_QUEUE_RETRY_AFTER` greater than the worker timeout (default 180 seconds). If queue
      processing is unavailable, queued work will wait; switch `WORKER_QUEUE_ENABLED` off to
      return to the existing synchronous scheduler behavior.
- [ ] If a buyer pays but an order stays `pending` (missed/rejected Paystack webhook), recover it
      with `php artisan store:reconcile-orders` — it re-verifies pending store orders against
      Paystack using the same checks as the webhook and marks genuinely-paid ones `paid` and
      queues the receipt. It runs automatically **hourly** from the scheduler (newest orders
      first), so a stuck order normally recovers within an hour; run the command by hand to
      recover immediately. Preview first with `--dry-run`; scope with `--store=<id>` or
      `--limit=<n>` (default 100, max 1000). It only handles store orders, not subscription
      billing events. If the same order is also invisible to the merchant, confirm the order's
      `store_id` matches that merchant's `users.store_id` — reconciling payment does not change
      order ownership.
- [ ] (Optional) Add a **second** cron job that pulls new code from GitHub automatically —
      see section **M. Automatic deploy from GitHub**.

## H. Security hardening

- [ ] Commission an **independent security and privacy review / penetration test** before launch.
- [ ] Turn on malware scanning for uploaded digital files; note that the app does **not** scan
      files today.
- [ ] Confirm login throttling is in place; consider an added WAF / fail2ban at the host.
- [ ] Restrict who can reach `/setup` and ensure it is completed promptly (it 404s once an admin
      exists).
- [ ] Confirm CSRF, session encryption, secure cookies and the merchant/subscription access
      gates behave as expected over HTTPS.
- [ ] Check the host's protections around `.env` and directory listing.
- [ ] Remove or rotate any credentials that were ever written down in plain text.
- [ ] Enable TOTP two-factor authentication for every administrator and merchant account
      (Account security → Set up two-factor authentication), and confirm each can sign in
      through `/mfa` and use a backup code. MFA is opt-in; require it for admins at minimum.
- [ ] Note the known limitations in `README.md` (verified download links, opt-in MFA,
      email/WhatsApp code password reset, no automated refunds/chargebacks) and decide
      compensating controls.

## I. Backups, monitoring and alerting

### Backup runbook

`scripts/backup.sh` captures everything needed to rebuild the app:

| Artifact | Contents |
|---|---|
| `db.sql.gz` | Full MySQL dump (`--single-transaction`, consistent InnoDB snapshot) |
| `files.tar.gz` | `storage/app` — private digital products, order-proof photos, product images |
| `env.backup` | `.env` — **contains APP_KEY and API secrets; encrypt or store offline** |
| `MANIFEST.txt` | Timestamp, app dir, git revision, DB name |

Schedule it nightly via cron (credentials are read from `.env` automatically):

```cron
30 3 * * * APP_DIR=/home/USER/saas-php BACKUP_GPG_RECIPIENT=you@example.com \
    bash /home/USER/saas-php/scripts/backup.sh >> /home/USER/saas-php/storage/logs/backup.log 2>&1
```

- `BACKUP_DIR` defaults to `~/sabicart-backups` (outside the web root); `KEEP_DAYS` (default 14)
  rotates old snapshots. Set `BACKUP_GPG_RECIPIENT` to a GPG key — without it the `.env` and
  customer data sit plaintext on disk.
- `APP_KEY` lives inside `.env`, so it is backed up with it — keep an **additional** offline copy
  of `APP_KEY` anyway; losing it makes every encrypted column (WhatsApp tokens, download links)
  permanently unreadable even with a perfect DB restore.

**Restore procedure** (tested order — files first is fine, DB last):

```bash
# 1. Files
mkdir -p /path/to/app && tar xzf files.tar.gz -C /path/to/app/storage/app
# 2. Database — into a scratch DB first when verifying
gunzip -c db.sql.gz | mysql -h HOST -u USER -p DBNAME
# 3. Config
cp env.backup /path/to/app/.env   # or keep the current .env if unchanged
cd /path/to/app && php artisan config:clear && php artisan migrate:status
```

**Verify a restore quarterly:** import the dump into a scratch database, confirm
`php artisan migrate:status` shows no pending migrations, spot-check one paid order and one
digital product's file hash, then drop the scratch DB. The files archive was verified to
extract byte-identical; the DB path must be exercised on the server (mysqldump is not
available on every host — if yours lacks it, use the hosting panel's backup or
`BACKUP_GPG_RECIPIENT`-encrypted `mysqldump` from a jump box).

- [ ] Schedule the nightly `scripts/backup.sh` cron above with `BACKUP_GPG_RECIPIENT` set.
- [ ] Move/copy backups off the server periodically (the default dir is local disk only).
- [ ] Perform and record one restore test per the procedure above.
- [ ] Keep an offline copy of `APP_KEY` separate from backups.
- [ ] Configure log rotation for `storage/logs` and monitor `LOG_LEVEL=warning` output.
- [ ] Set up uptime/health monitoring for the web endpoint and the cron job — `/admin/health`
      and the daily `platform:digest` email already cover queue/worker/failure signals.
- [ ] Define refund / cancellation / chargeback and pending-order reconciliation runbooks
      (Paystack refunds and subscription cancellation are **manual**).

## J. Legal and policy

- [ ] Review the published **Privacy Policy** (`/privacy`), **Terms of Service** (`/terms`) and
      **Data Deletion Instructions** (`/data-deletion`); confirm the `POLICY_OPERATOR`, address and
      `POLICY_CONTACT_EMAIL` values are correct, and obtain legal review before relying on them.
- [ ] Operate the data-deletion process the instructions describe (the app has no self-service
      deletion tool yet).
- [ ] Confirm merchant agreements, settlement terms and tax handling with a professional.

## K. Staged go-live verification (with live keys, low stakes)

- [ ] Create the **first real store** and complete the full owner flow: activation code →
      change password → store setup + Korapay verification → choose the commission plan or a
      plan → pay → dashboard unlocks. Confirm the setup-progress tracker shows each step's
      next action and owner (a pending verification should read as waiting on the platform).
- [ ] Confirm Paystack receives the charge in the **live** account and the platform webhook is
      verified (check the dashboard's subscription revenue and the store's Access = active).
- [ ] With a real, opted-in phone, run the shopper flow end to end: MENU → add digital and
      physical items → CART → CHECKOUT → pickup/delivery → pay → confirm order status and the
      digital download only after verified payment.
- [ ] After paying, confirm the browser returns to `/checkout/return`, the page shows the order
      number (and a WhatsApp button when a number is resolvable), and sending that order number
      on WhatsApp returns the receipt/tracking status. This path must work even if the Paystack
      webhook is delayed.
- [ ] Open `/track` in a private browser window. Confirm an order number from a receipt shows
      payment, fulfillment and items without a login; that an unpaid order is re-verified against
      Paystack; and that a malformed or unknown number fails with a clear message and no data.
      The tracker and `/checkout/return` link to each other for the same order.
- [ ] Replay the webhook and confirm no duplicate activation or fulfillment.
- [ ] Exercise the **subscription lifecycle** against Paystack test/live tooling:
      first verified payment activates access, a renewal extends `paid_until`
      once per reference, a failed renewal (`invoice.payment_failed`) sets
      `past_due`, merchant cancel stops renewals (`non-renewing`) while access
      continues to `paid_until`, a plan switch replaces the subscription cleanly,
      duplicate webhook deliveries are idempotent, and a subscription
      refund/dispute is audit-logged. Confirm an uncertain cancel (simulate a
      timeout) lands in `provider_cancel_state` and reconciles via Sync provider.
- [ ] Verify a second store cannot see the first store's products/orders (tenant isolation).
- [ ] Cancel or let a subscription lapse and confirm new sales stop and access re-locks; then
      confirm the renewal path restores access.
- [ ] Confirm the merchant "Balance owed" and the admin "Subscription revenue" both update.

## L. Rollback and incident plan

- [ ] Record the exact deploy steps and the previous working revision.
- [ ] Keep a database snapshot from just before go-live.
- [ ] Know how to disable checkout quickly (e.g. put the store into the admin-suspended/pending
      state) if payment or messaging breaks.
- [ ] Document who to contact at Paystack/Meta for account issues.

## M. Automatic deploy from GitHub (optional)

The app can pull new commits from GitHub on a schedule instead of uploading files by hand.
`scripts/deploy.sh` only **fast-forwards**, refuses to overwrite locally edited tracked files,
ignores runtime files (uploads, logs, `storage/framework/installed`, `vendor/`) and never
touches `.env`. When it refuses because of local changes it now logs the exact files and the
command to fix each one.

One-time setup — the server must be a **git checkout** of the repo:

- [ ] If `saas-php` was uploaded as a plain folder, convert it in place. `.env`, `vendor/`,
      `storage/` and uploads are all untracked, so nothing is lost:
      ```bash
      cd /home/CPANEL_USER/saas-php
      git init
      git remote add origin https://github.com/mexereum-hub/SabiCart.git
      git fetch origin master
      git checkout -b master --track origin/master
      ```
- [ ] Give the server read access to the private repo: add a **GitHub deploy key**
      (repo → Settings → Deploy keys, read-only) and use the SSH remote, or use a fine-grained
      read-only token in a git credential store. Confirm with `git fetch origin master`.
- [ ] Commit and push `scripts/deploy.sh` from your machine so the server can pull it.
- [ ] Run it once by hand and confirm it ends with "already up to date":
      `bash /home/CPANEL_USER/saas-php/scripts/deploy.sh`
- [ ] Add the **second** cPanel cron job, every 5 minutes (use your real paths/PHP binary):
      ```
      */5 * * * * APP_DIR=/home/CPANEL_USER/saas-php BRANCH=master PHP_BIN=/usr/local/bin/php bash /home/CPANEL_USER/saas-php/scripts/deploy.sh >> /home/CPANEL_USER/saas-php/storage/logs/deploy.log 2>&1
      ```
      If `/usr/local/bin/php` is not 8.4+, use e.g. `/opt/cpanel/ea-php84/root/usr/bin/php`.

What each run does (all logged to `storage/logs/deploy.log`):
`git fetch` → compare `HEAD` with `origin/master` → if different and the tracked tree is clean,
`git merge --ff-only` → `composer install` (only when `composer.lock` changed **and** Composer
exists) → `php artisan migrate --force` → `php artisan optimize:clear`.

Notes:

- cPanel appends its own PHP handler to `public/.htaccess` (`# php -- BEGIN cPanel-generated
  handler`). Because that block is host-specific but the file is tracked, a host that has it
  should run `git update-index --skip-worktree public/.htaccess` once, so git ignores the local
  difference and deploys are not blocked by it. If a future commit changes `.htaccess`, git will
  refuse the merge; clear the flag (`git update-index --no-skip-worktree public/.htaccess`),
  deploy, then re-append the cPanel block and set the flag again.
- New migrations are applied on deploy (the app only auto-migrates on first install).
- If a deploy logs `refusing to deploy because these tracked files have local changes`, do not
  reach for `FORCE=1` first. Read the listed files: a real edit made on the server should be
  committed (or stashed) so it is not silently lost; a change to
  `storage/framework/installed` is only the install timestamp and can be discarded with
  `git checkout -- storage/framework/installed`. `FORCE=1` throws local edits away.
- `.env` is never modified; if `.env.example` changed, the log warns you to review it.
- To pause auto-deploy, disable the cron entry.
- To roll back, check out an older commit (`git reset --hard <sha>` then
  `php artisan optimize:clear`). Migrations are additive; take a database snapshot before
  risky releases (see section **L**).

---

### Post-launch, first 30 days

- [ ] Watch failed webhooks, failed outbound messages and cron health daily.
- [ ] Reconcile the platform Paystack balance against recorded subscription revenue and merchant
      balances weekly.
- [ ] Settle merchant balances on your agreed schedule and keep a record.
- [ ] Review logs for errors and abuse; tune rate limits and worker batch sizes.
- [ ] Re-test the full flow after any code change and re-run `php artisan test`.
