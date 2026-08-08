<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Resolver::resolveSchemaBuilder()->hasTable('invoice_advance_tax_corrections')) {
            Resolver::resolveSchemaBuilder()->drop('invoice_advance_tax_corrections');
        }
        Resolver::resolveSchemaBuilder()->create('invoice_advance_tax_corrections', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('invoice_advance_tax_document_id');
            $table->foreignId('invoice_payment_refund_id')->nullable();
            $table->foreignId('corrects_document_id');
            $table->foreignId('correction_document_id');
            $table->string('cause', 30);
            $table->string('event_key', 80)->unique();
            $table->timestamps();
            $table->foreign('invoice_advance_tax_document_id', 'iatc_tax_document_fk')
                ->references('id')->on('invoice_advance_tax_documents')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('invoice_payment_refund_id', 'iatc_refund_fk')
                ->references('id')->on('invoice_payment_refunds')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('corrects_document_id', 'iatc_corrects_document_fk')
                ->references('id')->on('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreign('correction_document_id', 'iatc_correction_document_fk')
                ->references('id')->on('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->unique('correction_document_id', 'iatc_correction_document_unique');
            $table->index(['company_id', 'invoice_advance_tax_document_id'], 'iatc_company_document_idx');
        });

        DB::table('invoice_advance_tax_corrections')->insertUsing(
            ['company_id', 'invoice_advance_tax_document_id', 'invoice_payment_refund_id', 'corrects_document_id', 'correction_document_id', 'cause', 'event_key', 'created_at', 'updated_at'],
            DB::table('invoice_advance_tax_documents')
                ->select([
                    'company_id', 'id', DB::raw('NULL'), 'tax_document_id', 'correction_document_id',
                    DB::raw('\'payment_reversal\''), DB::raw('CONCAT(\'payment-reversal:\', invoice_payment_id)'),
                    'updated_at', 'updated_at',
                ])
                ->whereNotNull('correction_document_id'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_advance_tax_corrections');
    }
};
