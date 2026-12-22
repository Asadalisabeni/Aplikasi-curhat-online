<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_flags', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100);
            $table->char('country_code', 2)->nullable();
            $table->boolean('enabled')->default(false);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->foreign('country_code')->references('code')->on('countries');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100);
            $table->char('country_code', 2)->nullable();
            $table->json('value');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->foreign('country_code')->references('code')->on('countries');
        });

        foreach (['feature_flags', 'system_settings'] as $t) {
            // One global row (country_code NULL) per key: NULLs must not count as distinct.
            DB::statement(DB::getDriverName() === 'pgsql'
                ? "CREATE UNIQUE INDEX {$t}_key_country_unique ON {$t} (key, country_code) NULLS NOT DISTINCT"
                : "CREATE UNIQUE INDEX {$t}_key_country_unique ON {$t} (key, IFNULL(country_code, ''))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('feature_flags');
    }
};
