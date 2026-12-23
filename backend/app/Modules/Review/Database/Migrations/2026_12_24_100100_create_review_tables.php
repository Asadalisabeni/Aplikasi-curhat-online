<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('appointment_id')->unique()->constrained('appointments')->restrictOnDelete();
            $table->foreignUuid('client_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->restrictOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->string('status', 16)->default('published');
            $table->foreignUuid('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->string('moderation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['professional_id', 'status', 'created_at']);
        });

        Schema::create('review_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('review_id')->constrained('reviews')->restrictOnDelete();
            $table->foreignUuid('reported_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('status', 16)->default('open');
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['review_id', 'reported_by']);
            $table->index(['status', 'created_at']);
        });

        // Denormalised for listing; always recomputed from `reviews` in the same transaction as a change.
        Schema::create('professional_review_stats', function (Blueprint $table) {
            $table->foreignUuid('professional_id')->primary()->constrained('professional_profiles')->restrictOnDelete();
            $table->unsignedInteger('review_count')->default(0);
            $table->unsignedBigInteger('rating_sum')->default(0);
            $table->timestampTz('updated_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
            DB::statement("ALTER TABLE reviews ADD CONSTRAINT reviews_status_check CHECK (status IN ('published','hidden'))");
            DB::statement("ALTER TABLE review_reports ADD CONSTRAINT review_reports_status_check CHECK (status IN ('open','upheld','dismissed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_review_stats');
        Schema::dropIfExists('review_reports');
        Schema::dropIfExists('reviews');
    }
};
