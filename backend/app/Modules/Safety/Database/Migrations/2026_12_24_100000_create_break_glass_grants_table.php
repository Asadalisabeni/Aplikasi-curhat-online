<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Break-glass (security-architecture §4, DL-006): time-boxed, read-only access to one consultation session's
 * messages and clinical records, requested by a clinical safety officer and approved by a different person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('break_glass_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('consultation_sessions')->restrictOnDelete();
            $table->foreignUuid('incident_id')->nullable()->constrained('safety_incidents')->restrictOnDelete();
            $table->foreignUuid('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('category', 32);
            $table->text('reason');            // encrypted, "clinical" key ring
            $table->string('status', 16)->default('requested');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->unsignedInteger('access_count')->default(0);
            $table->timestampTz('last_accessed_at')->nullable();
            $table->timestampsTz();
            $table->index(['requested_by', 'session_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE break_glass_grants ADD CONSTRAINT break_glass_status_check CHECK (status IN ('requested','approved','rejected','revoked'))");
            DB::statement('ALTER TABLE break_glass_grants ADD CONSTRAINT break_glass_four_eyes CHECK (decided_by IS NULL OR decided_by <> requested_by)');
            DB::statement("ALTER TABLE break_glass_grants ADD CONSTRAINT break_glass_approved_expiry CHECK (status <> 'approved' OR expires_at IS NOT NULL)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('break_glass_grants');
    }
};
