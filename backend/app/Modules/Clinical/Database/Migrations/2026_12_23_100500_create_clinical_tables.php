<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P0 clinical data. Bodies are encrypted with the "clinical" key ring. No staff role can read these
 * through the app; a separate PostgreSQL schema + DB role (database-erd §1) is a Phase 9 hardening item.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Private to the author. Every save is a new version; versions are never changed or deleted.
        Schema::create('clinical_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('consultation_sessions')->restrictOnDelete();
            $table->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->text('body');
            $table->timestampTz('created_at');
            $table->unique(['session_id', 'author_id', 'version']);
        });

        // Written separately and shared with the client only on an explicit action; frozen once shared.
        Schema::create('consultation_summaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->unique()->constrained('consultation_sessions')->restrictOnDelete();
            $table->foreignUuid('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampTz('shared_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_summaries');
        Schema::dropIfExists('clinical_notes');
    }
};
