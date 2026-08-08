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
            $table->string('document_type', 32)->default('invoice')->change();
        });
    }

    /**
     * Keep the wider discriminator on rollback because narrowing can truncate issued document types.
     */
    public function down(): void
    {
    }
};
