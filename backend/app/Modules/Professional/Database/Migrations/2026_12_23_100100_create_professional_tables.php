<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_categories', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('name_id', 100);
            $table->string('name_en', 100);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('specializations', function (Blueprint $table) {
            $table->string('code', 60)->primary();
            $table->string('name_id', 120);
            $table->string('name_en', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('professional_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users');
            $table->string('category_code', 40);
            $table->char('country_code', 2);
            $table->string('public_name', 150);
            $table->text('bio')->nullable();
            $table->unsignedSmallInteger('years_experience')->default(0);
            $table->json('languages');
            $table->string('timezone', 64);
            $table->string('verification_status', 20)->default('draft');
            $table->boolean('accepting_bookings')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->foreign('category_code')->references('code')->on('professional_categories');
            $table->foreign('country_code')->references('code')->on('countries');
            $table->index(['verification_status', 'accepting_bookings', 'country_code']);
        });

        Schema::create('professional_specializations', function (Blueprint $table) {
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->string('specialization_code', 60);
            $table->primary(['professional_id', 'specialization_code']);
            $table->foreign('specialization_code')->references('code')->on('specializations');
            $table->index('specialization_code');
        });

        Schema::create('professional_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->string('type', 40);
            $table->text('number'); // encrypted (identity_docs)
            $table->string('issuer', 150);
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('file_path')->nullable(); // encrypted bytes on the private disk
            $table->string('file_mime', 100)->nullable();
            $table->unsignedInteger('file_size')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->index(['professional_id', 'type']);
            $table->index(['status', 'expires_on']);
        });

        Schema::create('professional_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->string('status', 20);
            $table->foreignUuid('reviewer_id')->nullable()->constrained('users');
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('service_offerings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('professional_id')->constrained('professional_profiles')->cascadeOnDelete();
            $table->string('method', 20);
            $table->unsignedSmallInteger('duration_min');
            $table->unsignedBigInteger('price_minor');
            $table->char('currency', 3);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['professional_id', 'method', 'active']);
            $table->index(['currency', 'price_minor']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Name/bio search (docs/02-architecture/database-erd.md §4).
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX professional_profiles_search_trgm ON professional_profiles USING gin ((public_name || \' \' || coalesce(bio, \'\')) gin_trgm_ops)');
            DB::statement('ALTER TABLE service_offerings ADD CONSTRAINT service_offerings_price_positive CHECK (price_minor > 0)');
            DB::statement('ALTER TABLE service_offerings ADD CONSTRAINT service_offerings_duration_valid CHECK (duration_min BETWEEN 15 AND 180)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_offerings');
        Schema::dropIfExists('professional_verifications');
        Schema::dropIfExists('professional_credentials');
        Schema::dropIfExists('professional_specializations');
        Schema::dropIfExists('professional_profiles');
        Schema::dropIfExists('specializations');
        Schema::dropIfExists('professional_categories');
    }
};
