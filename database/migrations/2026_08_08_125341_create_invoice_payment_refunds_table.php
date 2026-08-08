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
        Resolver::resolveSchemaBuilder()->create('invoice_payment_refunds', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('invoice_payment_id')->constrained('invoice_payments')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('refunded_on');
            $table->string('reason', 500);
            $table->string('reference', 190)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'invoice_id', 'refunded_on']);
            $table->index(['invoice_payment_id', 'reversed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_payment_refunds');
    }
};
