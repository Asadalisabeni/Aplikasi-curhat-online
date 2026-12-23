<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Double-entry ledger (database-erd §3.4). On PostgreSQL the database itself enforces the invariants:
 * journals and entries cannot be updated or deleted, and every journal must balance at commit time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8);
            $table->string('owner_type', 32)->nullable();
            $table->uuid('owner_id')->nullable();
            $table->string('owner_key', 64)->default(''); // owner_id or '' — makes the unique key work with NULL owners
            $table->char('currency', 3);
            $table->string('normal_side', 6);
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['code', 'owner_key', 'currency']);
        });

        Schema::create('ledger_journals', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('type', 48);
            $table->string('source_type', 48);
            $table->uuid('source_id');
            $table->string('idempotency_key', 150)->unique();
            $table->char('currency', 3);
            $table->foreignId('reverses_journal_id')->nullable()->unique()->constrained('ledger_journals');
            $table->foreignUuid('posted_by')->nullable()->constrained('users');
            $table->string('memo', 255)->nullable();
            $table->timestampTz('posted_at');
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained('ledger_journals');
            $table->foreignId('account_id')->constrained('ledger_accounts');
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->char('currency', 3);
            $table->index(['account_id', 'id']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_one_side CHECK ((debit_minor > 0 AND credit_minor = 0) OR (credit_minor > 0 AND debit_minor = 0))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_reject_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'ledger is append-only: % on % is not allowed', TG_OP, TG_TABLE_NAME USING ERRCODE = 'P0001';
            END $$;

            CREATE TRIGGER ledger_journals_append_only BEFORE UPDATE OR DELETE ON ledger_journals
                FOR EACH ROW EXECUTE FUNCTION ledger_reject_change();
            CREATE TRIGGER ledger_entries_append_only BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_reject_change();
            CREATE TRIGGER ledger_journals_no_truncate BEFORE TRUNCATE ON ledger_journals
                FOR EACH STATEMENT EXECUTE FUNCTION ledger_reject_change();
            CREATE TRIGGER ledger_entries_no_truncate BEFORE TRUNCATE ON ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION ledger_reject_change();

            CREATE OR REPLACE FUNCTION ledger_check_balanced() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE d numeric; c numeric; n int; cur int;
            BEGIN
                SELECT COALESCE(SUM(debit_minor), 0), COALESCE(SUM(credit_minor), 0), COUNT(*), COUNT(DISTINCT currency)
                  INTO d, c, n, cur FROM ledger_entries WHERE journal_id = NEW.journal_id;
                IF d <> c OR n < 2 OR cur <> 1 THEN
                    RAISE EXCEPTION 'ledger journal % is unbalanced (debit %, credit %, lines %, currencies %)', NEW.journal_id, d, c, n, cur
                        USING ERRCODE = 'P0001';
                END IF;
                RETURN NULL;
            END $$;

            CREATE CONSTRAINT TRIGGER ledger_entries_balanced AFTER INSERT ON ledger_entries
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION ledger_check_balanced();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_entries_balanced ON ledger_entries;
                DROP TRIGGER IF EXISTS ledger_entries_append_only ON ledger_entries;
                DROP TRIGGER IF EXISTS ledger_journals_append_only ON ledger_journals;
                DROP TRIGGER IF EXISTS ledger_entries_no_truncate ON ledger_entries;
                DROP TRIGGER IF EXISTS ledger_journals_no_truncate ON ledger_journals;
                DROP FUNCTION IF EXISTS ledger_check_balanced(); DROP FUNCTION IF EXISTS ledger_reject_change();');
        }
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_journals');
        Schema::dropIfExists('ledger_accounts');
    }
};
