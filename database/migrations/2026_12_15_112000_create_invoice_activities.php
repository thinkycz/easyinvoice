<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Each activity belongs to exactly one workspace and document.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->create('invoice_activities', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('event', 48);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at');
            $table->index(['company_id', 'invoice_id', 'id']);
        });
    }

    /**
     * Retain the actual invoice records on rollback.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_activities');
    }
};
