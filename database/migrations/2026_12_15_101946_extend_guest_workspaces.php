<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Thinkycz\LaravelCore\Support\Resolver;

return new class extends Migration {
    /**
     * Add optional recovery and versioned working copies without changing issued invoices.
     */
    public function up(): void
    {
        $schema = Resolver::resolveSchemaBuilder();
        $schema->table('users', static function (Blueprint $table): void {
            $table->char('guest_recovery_hash', 64)->nullable()->unique();
        });
        $schema->create('invoice_drafts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slot', 64);
            $table->unsignedBigInteger('revision');
            $table->longText('payload')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'slot']);
        });
    }
};
