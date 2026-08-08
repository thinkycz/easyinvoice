<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->create('clients', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('name');
            $table->string('registration_number', 20)->nullable();
            $table->string('vat_number', 24)->nullable();
            $table->string('street');
            $table->string('city', 120);
            $table->string('postal_code', 16);
            $table->char('country_code', 2)->default('CZ');
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->unsignedSmallInteger('payment_due_days')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index('name');
            $table->index(['company_id', 'archived_at']);
        });
    }
};
