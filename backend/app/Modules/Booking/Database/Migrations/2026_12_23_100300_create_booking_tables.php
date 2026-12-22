<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_id')->constrained('users');
            $table->foreignUuid('professional_id')->constrained('professional_profiles');
            $table->foreignUuid('service_offering_id')->constrained('service_offerings');
            $table->string('type', 20)->default('scheduled');
            // Snapshot at booking time: later price/offering changes never alter an existing appointment.
            $table->string('method', 20);
            $table->unsignedSmallInteger('duration_min');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 20);
            $table->timestampTz('hold_expires_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['client_id', 'starts_at']);
            $table->index(['professional_id', 'starts_at']);
            $table->index(['status', 'hold_expires_at']);
        });

        Schema::create('appointment_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Double booking is prevented by the database itself (docs/02-architecture/database-erd.md §3.3).
            DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
            $blocking = "status IN ('held','pending_payment','confirmed','in_progress')";
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap_professional
                EXCLUDE USING gist (professional_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE ({$blocking})");
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap_client
                EXCLUDE USING gist (client_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE ({$blocking})");
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_time_order CHECK (ends_at > starts_at)');
            DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_valid CHECK (status IN ('held','pending_payment','confirmed','in_progress','completed','cancelled','expired','no_show'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_history');
        Schema::dropIfExists('appointments');
    }
};
