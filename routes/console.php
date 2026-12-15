<?php

declare(strict_types=1);

use App\Services\AccountRestoreService;
use Illuminate\Support\Facades\Artisan;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Resolver;

Artisan::command('accounts:restore {archive}', function (string $archive): void {
    Resolver::resolve(AccountRestoreService::class)->restore($archive, Config::inject()->assertString('filesystems.backup_password'));
})->purpose('Restore an encrypted account snapshot into an empty isolated environment');
