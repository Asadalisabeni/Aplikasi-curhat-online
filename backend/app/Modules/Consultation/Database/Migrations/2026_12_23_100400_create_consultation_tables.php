<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->unique()->constrained('appointments')->restrictOnDelete();
            $table->string('room_name', 64)->unique();
            $table->string('status', 16)->default('open');
            $table->timestampTz('started_at');
            $table->timestampTz('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('end_reason', 32)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'started_at']);
        });

        // Who connected when. No content, only presence (used for no-show and dispute handling).
        Schema::create('session_connection_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('session_id')->constrained('consultation_sessions')->cascadeOnDelete();
            $table->string('participant_role', 16);
            $table->string('event', 16);
            $table->string('source', 16);
            $table->string('provider_event_id', 100)->nullable()->unique();
            $table->timestampTz('occurred_at');
            $table->index(['session_id', 'occurred_at']);
        });

        Schema::create('consultation_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('session_id')->constrained('consultation_sessions')->restrictOnDelete();
            $table->foreignUuid('sender_id')->constrained('users')->restrictOnDelete();
            $table->string('sender_role', 16);
            $table->uuid('client_message_id');
            // Encrypted with the "messages" key ring (fe1:...); never stored in plain text.
            $table->text('body');
            $table->timestampTz('created_at');
            $table->unique(['session_id', 'sender_id', 'client_message_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE consultation_sessions ADD CONSTRAINT consultation_sessions_status_check CHECK (status IN ('open','ended'))");
            DB::statement("ALTER TABLE session_connection_events ADD CONSTRAINT session_connection_events_event_check CHECK (event IN ('joined','left'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_messages');
        Schema::dropIfExists('session_connection_events');
        Schema::dropIfExists('consultation_sessions');
    }
};
