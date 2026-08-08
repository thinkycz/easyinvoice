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
        $schema = Resolver::resolveSchemaBuilder();
        if (!$schema->hasColumn('invoices', 'source_proforma_id')) {
            $schema->table('invoices', static function (Blueprint $table): void {
                $table->foreignId('source_proforma_id')->nullable()->after('corrected_invoice_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
                $table->decimal('advance_applied_amount', 14, 2)->default(0)->after('total_with_vat');
                $table->date('tax_date')->nullable()->change();
                $table->unique(['source_proforma_id']);
                $table->index(['company_id', 'source_proforma_id']);
            });
        }

        $schema->table('invoice_sequences', static function (Blueprint $table): void {
            $table->index('company_id');
            $table->dropUnique(['company_id', 'period']);
            $table->string('sequence_type', 20)->default('official')->after('company_id');
            $table->unique(['company_id', 'sequence_type', 'period']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->table('invoice_sequences', static function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'sequence_type', 'period']);
            $table->dropColumn('sequence_type');
            $table->unique(['company_id', 'period']);
            $table->dropIndex(['company_id']);
        });

        Resolver::resolveSchemaBuilder()->table('invoices', static function (Blueprint $table): void {
            $table->dropUnique(['source_proforma_id']);
            $table->dropConstrainedForeignId('source_proforma_id');
            $table->dropColumn('advance_applied_amount');
            $table->date('tax_date')->nullable(false)->change();
        });
    }
};
