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
        // SAF-02: per-country contacts, never hard-coded. Shown only while their verification is current.
        Schema::create('emergency_resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('country_code', 2)->index();
            $table->string('name', 150);
            $table->string('phone', 40);
            $table->string('description', 500)->nullable();
            $table->string('hours', 100)->nullable();
            $table->json('languages');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('review_due_on')->nullable();
            $table->timestampsTz();
        });

        // SAF-04 / SAF-05 / SAF-10: incidents raised by professionals and reports by clients.
        Schema::create('safety_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->nullable()->constrained('consultation_sessions')->restrictOnDelete();
            $table->foreignUuid('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('reporter_role', 16);
            $table->string('kind', 32);
            $table->string('severity', 16);
            $table->text('description');      // encrypted, "clinical" key ring
            $table->text('actions_taken')->nullable(); // encrypted, "clinical" key ring
            $table->string('status', 16)->default('open');
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'severity', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE safety_incidents ADD CONSTRAINT safety_incidents_severity_check CHECK (severity IN ('low','medium','high','critical'))");
            DB::statement("ALTER TABLE safety_incidents ADD CONSTRAINT safety_incidents_status_check CHECK (status IN ('open','in_review','closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_incidents');
        Schema::dropIfExists('emergency_resources');
    }
};
