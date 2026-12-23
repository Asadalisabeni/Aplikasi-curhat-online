<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->string('locale', 10);
            $table->string('channel', 16);           // in_app | email | push
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->boolean('active')->default(true);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['key', 'locale', 'channel']);
        });

        // In-app inbox.
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 64);
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->json('data')->nullable();        // ids for deep links only, never content
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['user_id', 'created_at']);
        });

        // One row per (event, user, channel): makes every notification at-most-once even if triggered twice.
        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('dedupe_key', 191);
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 64);
            $table->string('channel', 16);
            $table->string('status', 16);            // sent | skipped | failed
            $table->string('detail', 255)->nullable();
            $table->timestampTz('created_at');
            $table->unique(['dedupe_key', 'user_id', 'channel']);
            $table->index(['type', 'created_at']);
        });

        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token');                   // encrypted, "personal" key ring
            $table->string('platform', 16);          // android | ios
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE notification_templates ADD CONSTRAINT notification_templates_channel_check CHECK (channel IN ('in_app','email','push'))");
            // Push text is shown on lock screens: no placeholders at all (DL-007).
            DB::statement("ALTER TABLE notification_templates ADD CONSTRAINT notification_templates_push_generic CHECK (channel <> 'push' OR (position(':' in title) = 0 AND position(':' in body) = 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('notification_templates');
    }
};
