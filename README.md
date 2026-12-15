# EasyInvoice

EasyInvoice opens the invoice editor directly. Guests can issue invoices, record payments, download PDFs and back up their workspace. Accounts add durable storage, email and recurring invoices. The first release covers ordinary Czech domestic invoicing. Accounting packages, AI and historical imports are unavailable in production.

## Deploying the first release

Build in a fresh release directory. Keep both lockfiles and the local package under `packages/thinkycz/laravel-core`. Use PHP 8.5 CLI and FPM with Composer 2, PDO MySQL, GD, ZIP, DOM, mbstring and phpredis. Enable PCNTL on the worker CLI. The build needs Node.js 22.12+ and npm. Use MySQL 8 and Redis.

1. Back up the database and private files before upgrading. Mount persistent writable storage at `storage` and make `bootstrap/cache` writable. Serve only `public` over HTTPS. Keep the cached configuration private.
2. Inject the following settings into the build and runtime from your secret manager. The production target supports injected variables without a dotenv file.
    - Set `APP_ENV=production`, `APP_NAME=EasyInvoice` and the public HTTPS `APP_URL`. Set `TRUSTED_PROXIES` only for your own proxy addresses. Generate a unique `APP_KEY` once with `php artisan key:generate --show` in an isolated development install. Keep it stable across releases.
    - Set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Set `REDIS_HOST`, `REDIS_PORT` and applicable Redis credentials. Keep Redis private and persistent. Sessions, cache and queued jobs use Redis by default.
    - Configure `MAIL_DRIVER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`. Set `MAIL_EHLO_DOMAIN` if required. Test delivery and domain authentication before accepting users.
    - Set `INVOICE_BACKUP_PASSWORD` and configure the off-site mirror following [backup and recovery](docs/restore.md). Test restoration in isolation.
3. Run `make production` from the release root. This installs pinned dependencies, builds assets, caches configuration, migrates the database, links public storage, signals workers and leaves maintenance mode. Coordinate traffic and worker restarts with the switch to the new directory.
4. Supervise `provision/supervisor/default.sh` from the active release root with automatic restart on every exit. The default worker timeout is 300 seconds and Redis retries after 360 seconds. Run `provision/crontab/scheduler.sh` from the same directory every minute. Monitor failed jobs, scheduler execution, storage capacity and backup freshness.
5. Before opening traffic, check a guest invoice, PDF download, registration, verification email, queued invoice delivery and workspace backup on the deployed host. Confirm that another browser cannot retrieve the invoice. Verify operator details, privacy disclosures and supported document examples before public use.

## Development and checks

Use a separate local database and a unique local application key. Run `composer install`, `npm ci --install-links`, `php artisan migrate` and `composer run dev` with local configuration. Run `make fix`, `make check` and `make e2e` with Playwright Chromium installed. Use a disposable MySQL test database for the concurrent issuance test. Never run the test suite against live data.
