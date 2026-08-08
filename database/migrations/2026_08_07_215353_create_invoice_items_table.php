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
        Resolver::resolveSchemaBuilder()->create('invoice_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnUpdate()->cascadeOnDelete();
            $table->text('description');
            $table->decimal('quantity', 12, 3);
            $table->string('unit', 20);
            $table->decimal('unit_price_without_vat', 14, 2);
            $table->decimal('vat_rate_snapshot', 5, 2);
            $table->decimal('total_without_vat', 14, 2);
            $table->decimal('total_vat', 14, 2);
            $table->decimal('total_with_vat', 14, 2);
            $table->unsignedSmallInteger('order_index');
            $table->timestamps();
            $table->index(['invoice_id', 'order_index']);
        });
    }
};
