<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policy_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 32);
            $table->char('country_code', 2);
            $table->string('locale', 10);
            $table->string('version', 32);
            $table->string('title');
            $table->string('url');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->foreign('country_code')->references('code')->on('countries');
            $table->unique(['type', 'country_code', 'locale', 'version']);
            $table->index(['type', 'country_code', 'published_at']);
        });

        Schema::create('user_consents', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->foreignUuid('policy_document_id')->constrained('policy_documents');
            $table->string('purpose', 32);
            $table->boolean('granted');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'purpose', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_consents');
        Schema::dropIfExists('policy_documents');
    }
};
