<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\InvoiceActivityService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        InvoiceActivityService::register();
        Queue::failing(static function (JobFailed $event): void {
            Log::error('Queue job failed', ['job' => $event->job->resolveName(), 'error' => $event->exception::class]);
        });
        DB::listen(static function (QueryExecuted $event): void {
            if ($event->time > 750) { Log::warning('Slow database query', ['milliseconds' => $event->time, 'query_hash' => \hash('sha256', $event->sql)]); }
        });
    }
}
