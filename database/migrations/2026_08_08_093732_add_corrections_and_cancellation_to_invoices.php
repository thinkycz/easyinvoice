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
        Resolver::resolveSchemaBuilder()->table('invoices', static function (Blueprint $table): void {
            $table->string('document_type', 20)->default('invoice')->after('status');
            $table->foreignId('corrected_invoice_id')->nullable()->after('document_type')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->text('correction_reason')->nullable()->after('corrected_invoice_id');
            $table->date('correction_date')->nullable()->after('correction_reason');
            $table->timestamp('cancelled_at')->nullable()->after('paid_at');
            $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_at')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->text('cancellation_reason')->nullable()->after('cancelled_by_user_id');
            $table->date('due_date')->nullable()->change();
            $table->index(['company_id', 'document_type', 'status']);
            $table->index(['company_id', 'corrected_invoice_id', 'status']);
        });

        Resolver::resolveSchemaBuilder()->table('invoice_items', static function (Blueprint $table): void {
            $table->foreignId('corrected_invoice_item_id')->nullable()->after('invoice_id')->constrained('invoice_items')->cascadeOnUpdate()->restrictOnDelete();
            $table->index(['corrected_invoice_item_id', 'invoice_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->table('invoice_items', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('corrected_invoice_item_id');
        });

        Resolver::resolveSchemaBuilder()->table('invoices', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cancelled_by_user_id');
            $table->dropConstrainedForeignId('corrected_invoice_id');
            $table->dropColumn(['document_type', 'correction_reason', 'correction_date', 'cancelled_at', 'cancellation_reason']);
            $table->date('due_date')->nullable(false)->change();
        });
    }
};
