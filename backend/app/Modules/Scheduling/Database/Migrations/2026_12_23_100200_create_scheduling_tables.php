<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO-8601: 1 = Monday … 7 = Sunday
            $table->time('start_local');
            $table->time('end_local');
            $table->timestamps();

            $table->index(['professional_id', 'weekday']);
        });

        Schema::create('availability_exceptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason', 200)->nullable();
            $table->timestamps();

            $table->index(['professional_id', 'starts_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE availability_rules ADD CONSTRAINT availability_rules_weekday CHECK (weekday BETWEEN 1 AND 7)');
            DB::statement('ALTER TABLE availability_rules ADD CONSTRAINT availability_rules_order CHECK (end_local > start_local)');
            DB::statement('ALTER TABLE availability_exceptions ADD CONSTRAINT availability_exceptions_order CHECK (ends_at > starts_at)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_exceptions');
        Schema::dropIfExists('availability_rules');
    }
};
