<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Browser submission identifiers are unique per invoice.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->table('invoice_payments', static function (Blueprint $table): void {
            $table->uuid('submission_id')->nullable();
            $table->unique(['invoice_id', 'submission_id']);
        });
    }
};
