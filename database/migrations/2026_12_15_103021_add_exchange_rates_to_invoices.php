<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Preserve original currency and historical rate metadata.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->table('invoices', static function (Blueprint $table): void {
            $table->decimal('exchange_rate', 12, 6)->nullable();
            $table->date('rate_date')->nullable();
            $table->string('rate_source', 12)->nullable();
            $table->index(['company_id', 'currency', 'issue_date']);
        });
    }
};
