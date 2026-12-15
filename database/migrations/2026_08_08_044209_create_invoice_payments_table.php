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
        Resolver::resolveSchemaBuilder()->create('invoice_payments', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('paid_on');
            $table->string('source', 20);
            $table->string('variable_symbol', 20)->nullable();
            $table->string('reference', 190)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_user_id')->nullable()->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'invoice_id', 'paid_on']);
            $table->index(['company_id', 'paid_on']);
            $table->index(['invoice_id', 'reversed_at']);
        });

        $this->backfill();
    }

    /**
     * Copy payments from the historical invoice status and settlement date.
     */
    public function backfill(): void
    {
        DB::table('invoice_payments')->insertUsing(
            [
                'company_id', 'invoice_id', 'recorded_by_user_id', 'amount', 'paid_on', 'source',
                'variable_symbol', 'reference', 'note', 'reversed_at', 'reversed_by_user_id',
                'reversal_reason', 'created_at', 'updated_at',
            ],
            DB::table('invoices')
                ->select([
                    'company_id', 'id', 'created_by', 'total_with_vat', 'paid_at',
                    DB::raw('\'mark_paid\''), 'variable_symbol', DB::raw('NULL'), DB::raw('NULL'),
                    DB::raw('NULL'), DB::raw('NULL'), DB::raw('NULL'), 'updated_at', 'updated_at',
                ])
                ->where('status', 'paid')
                ->whereNotNull('paid_at'),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->dropIfExists('invoice_payments');
    }
};
