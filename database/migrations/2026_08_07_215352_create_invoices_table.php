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
        Resolver::resolveSchemaBuilder()->create('invoices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('number', 20)->nullable();
            $table->string('variable_symbol', 20)->nullable();
            $table->date('issue_date');
            $table->date('tax_date');
            $table->date('due_date');
            $table->char('currency', 3)->default('CZK');
            $table->text('notes')->nullable();
            $table->decimal('total_without_vat', 14, 2)->default(0);
            $table->decimal('total_vat', 14, 2)->default(0);
            $table->decimal('total_with_vat', 14, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->json('company_snapshot')->nullable();
            $table->json('client_snapshot')->nullable();
            $table->json('bank_snapshot')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->date('paid_at')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamp('pdf_generated_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'status', 'due_date']);
            $table->index(['company_id', 'issue_date']);
        });
    }
};
