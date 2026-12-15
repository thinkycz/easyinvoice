<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * All reusable editor settings belong to a company.
     */
    public function up(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        $schema->create('company_preferences', static function (Blueprint $table): void {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('template', 16);
            $table->char('accent', 7);
            $table->text('footer')->nullable();
            $table->text('instructions')->nullable();
            $table->longText('logo')->nullable();
        });
        $schema->create('catalog_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('description', 255);
            $table->string('unit', 20);
            $table->decimal('unit_price_without_vat', 14, 2);
            $table->decimal('vat_rate', 5, 2);
        });
    }
};
