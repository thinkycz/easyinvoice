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
        Resolver::resolveSchemaBuilder()->create('companies', static function (Blueprint $table): void {
            $table->id();
            $table->string('legal_name');
            $table->string('display_name')->nullable();
            $table->string('registration_number', 20)->nullable();
            $table->string('vat_number', 24)->nullable();
            $table->boolean('is_vat_payer')->default(true);
            $table->string('street');
            $table->string('city', 120);
            $table->string('postal_code', 16);
            $table->char('country_code', 2)->default('CZ');
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->string('bank_account', 40);
            $table->string('bank_code', 4);
            $table->unsignedSmallInteger('default_due_days')->default(14);
            $table->timestamps();
            $table->index('legal_name');
        });

        Resolver::resolveSchemaBuilder()->create('company_user', static function (Blueprint $table): void {
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['company_id', 'user_id']);
        });

        Resolver::resolveSchemaBuilder()->table('users', static function (Blueprint $table): void {
            $table->foreignId('active_company_id')
                ->nullable()
                ->after('id')
                ->constrained('companies')
                ->nullOnDelete()
                ->cascadeOnUpdate();
        });
    }
};
