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
        Resolver::resolveSchemaBuilder()->create('invoice_vat_settlement_lines', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('vat_rate', 10);
            $table->decimal('supply_base_amount', 14, 2);
            $table->decimal('supply_vat_amount', 14, 2);
            $table->decimal('supply_gross_amount', 14, 2);
            $table->decimal('advance_base_amount', 14, 2);
            $table->decimal('advance_vat_amount', 14, 2);
            $table->decimal('advance_gross_amount', 14, 2);
            $table->decimal('difference_base_amount', 14, 2);
            $table->decimal('difference_vat_amount', 14, 2);
            $table->decimal('difference_gross_amount', 14, 2);
            $table->timestamps();
            $table->unique(['invoice_id', 'vat_rate']);
            $table->index(['company_id', 'invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_vat_settlement_lines');
    }
};
