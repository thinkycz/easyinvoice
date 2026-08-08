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
        Resolver::resolveSchemaBuilder()->create('invoice_advance_allocations', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('proforma_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('final_invoice_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('invoice_payment_id')->unique()->constrained('invoice_payments')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->index(['company_id', 'proforma_id']);
            $table->index(['company_id', 'final_invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_advance_allocations');
    }
};
