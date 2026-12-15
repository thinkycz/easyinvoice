import { defineConfig, devices } from '@playwright/test';

import { randomUUID } from 'node:crypto';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const work = join(tmpdir(), 'easyinvoice-' + randomUUID());

export default defineConfig({
    metadata: { mailbox: join(work, 'storage/logs/mail.log') },
    testDir: './tests/e2e',
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 2 : 0,
    workers: 1,
    reporter: [['list'], ['html', { open: 'never' }]],
    timeout: 30000,
    use: {
        baseURL: 'http://127.0.0.1:8173',
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        actionTimeout: 10000,
        navigationTimeout: 15000,
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: {
        command: `set -eu
            work="$E2E_WORK"
            mkdir -m 700 "$work"
            trap 'rm -rf "$work"' EXIT
            trap 'exit 0' TERM
            export LARAVEL_STORAGE_PATH="$work/storage"
            export APP_CONFIG_CACHE="$work/config.php"
            export DB_DATABASE="$work/test.sqlite"
            mkdir -p "$work/storage/framework/views" "$work/storage/framework/sessions" "$work/storage/framework/cache/data" "$work/storage/logs"
            touch "$DB_DATABASE"
            php artisan migrate --no-interaction
            cd public
            php -d variables_order=EGPCS -S 127.0.0.1:8173 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: 'http://127.0.0.1:8173',
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
        reuseExistingServer: false,
        timeout: 60000,
        env: {
            E2E_WORK: work,
            APP_ENV: 'testing',
            APP_URL: 'http://127.0.0.1:8173',
            DB_CONNECTION: 'sqlite',
            SESSION_DRIVER: 'file',
            QUEUE_DRIVER: 'sync',
            CACHE_DRIVER: 'file',
            SESSION_SECURE_COOKIE: 'false',
            MAIL_DRIVER: 'log',
            E2E_DISABLE_THROTTLE: 'true',
        },
    },
});
