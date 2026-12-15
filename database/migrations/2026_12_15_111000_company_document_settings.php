<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Czech remains the language for all existing businesses.
     */
    public function up(): void
    {
        Resolver::resolveSchemaBuilder()->table('companies', static function (Blueprint $table): void {
            $table->string('document_language', 2)->default('cs');
            $table->string('bic', 11)->nullable();
        });
    }

    /**
     * Remove preferences only. Issued documents retain their snapshots.
     */
    public function down(): void
    {
        Resolver::resolveSchemaBuilder()->table('companies', static function (Blueprint $table): void {
            $table->dropColumn(['document_language', 'bic']);
        });
    }
};
