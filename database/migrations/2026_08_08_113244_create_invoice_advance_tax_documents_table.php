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
        Resolver::resolveSchemaBuilder()->create('invoice_advance_tax_documents', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('proforma_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('invoice_payment_id')->unique()->constrained('invoice_payments')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('tax_document_id')->unique()->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('correction_document_id')->nullable()->unique()->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'proforma_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_advance_tax_documents');
    }
};
