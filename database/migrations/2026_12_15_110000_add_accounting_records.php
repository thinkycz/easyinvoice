<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Preserve legacy company settings and every issued document.
     */
    public function up(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        $schema->table('companies', static function (Blueprint $table): void {
            $table->string('register_entry')->nullable();
        });
        $schema->create('company_vat_periods', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('effective_on');
            $table->boolean('payer');
            $table->unique(['company_id', 'effective_on']);
        });
        $schema->create('number_series', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('prefix', 6);
            $table->boolean('monthly');
            $table->boolean('separator');
            $table->unsignedTinyInteger('padding');
            $table->unsignedInteger('starting');
            $table->string('first_period', 6);
            $table->json('counters');
            $table->unique(['company_id', 'kind']);
        });
        $schema->create('accounting_exports', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->json('summary');
            $table->timestamp('created_at');
        });
        $schema->create('import_batches', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->json('report');
            $table->timestamp('created_at');
        });
        $schema->create('historical_invoices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->string('number', 64);
            $table->string('source_id', 100);
            $table->json('payload');
            $table->longText('original_pdf')->nullable();
            $table->unique(['company_id', 'number']);
            $table->unique(['company_id', 'source_id']);
        });
    }

    /**
     * Roll back only the new accounting structures.
     */
    public function down(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        foreach (['historical_invoices', 'import_batches', 'accounting_exports', 'number_series', 'company_vat_periods'] as $name){
            $schema->dropIfExists($name);
        }
        $schema->table('companies', static function (Blueprint $table): void {$table->dropColumn('register_entry'); });
    }
};
