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
        Resolver::resolveSchemaBuilder()->create('invoice_schedules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 12);
            $table->string('mode', 12);
            $table->string('state', 12)->default('active');
            $table->date('starts_on');
            $table->date('next_on');
            $table->date('ends_on')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_on']);
        });
        Resolver::resolveSchemaBuilder()->create('invoice_schedule_runs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_schedule_id')->constrained()->cascadeOnDelete();
            $table->date('occurrence');
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('result', 20);
            $table->timestamps();
            $table->unique(['invoice_schedule_id', 'occurrence']);
        });
    }
};
