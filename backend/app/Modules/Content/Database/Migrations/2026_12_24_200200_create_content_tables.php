<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->json('names');                       // {"id": "...", "en": "..."}
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('articles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('category_id')->constrained('content_categories');
            $table->string('locale', 10);
            $table->char('country_code', 2)->nullable(); // null = all countries
            $table->string('slug', 120);
            $table->string('title', 150);
            $table->string('summary', 300);
            $table->text('body');                        // Markdown
            $table->string('status', 24)->index();
            $table->foreignUuid('author_id')->constrained('users');
            $table->uuid('reviewer_professional_id')->nullable(); // Professional module id (no cross-module FK)
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users');
            $table->string('review_note', 1000)->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users');
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['locale', 'slug']);
            $table->index(['status', 'locale', 'published_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE articles ADD CONSTRAINT articles_status_check CHECK (status IN ('draft','in_review','changes_requested','approved','published','archived'))");
            // Nothing is published without a recorded professional review (10.1).
            DB::statement("ALTER TABLE articles ADD CONSTRAINT articles_published_reviewed CHECK (status NOT IN ('approved','published') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL))");
            DB::statement('ALTER TABLE articles ADD CONSTRAINT articles_reviewer_not_author CHECK (reviewed_by IS NULL OR reviewed_by <> author_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
        Schema::dropIfExists('content_categories');
    }
};
