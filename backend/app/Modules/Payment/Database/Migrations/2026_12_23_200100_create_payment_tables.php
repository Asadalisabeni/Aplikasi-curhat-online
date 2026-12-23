<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operational payment tables. Money amounts are ISO 4217 minor units. Balances are never stored here:
 * they come from the ledger. No card data is ever stored (the gateway hosts the payment page).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Four-eyes: proposed by finance (commission.propose), approved by someone else (commission.approve).
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('country_code', 2);
            $table->string('category_code', 32)->nullable(); // null = every category
            $table->unsignedSmallInteger('commission_bps');
            $table->timestampTz('effective_from');
            $table->string('status', 16);
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('proposed_by')->nullable()->constrained('users');
            $table->foreignUuid('decided_by')->nullable()->constrained('users');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index(['country_code', 'status', 'effective_from']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();
            $table->foreignUuid('appointment_id')->unique()->constrained('appointments');
            $table->foreignUuid('client_id')->constrained('users');
            $table->foreignUuid('professional_id')->constrained('professional_profiles');
            $table->char('currency', 3);
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('platform_fee_minor');
            $table->unsignedBigInteger('professional_amount_minor');
            $table->unsignedBigInteger('client_fee_minor')->default(0);
            $table->unsignedSmallInteger('commission_bps');
            $table->foreignUuid('commission_rule_id')->nullable()->constrained('commission_rules');
            $table->string('status', 24);
            $table->unsignedBigInteger('refunded_minor')->default(0);
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('service_completed_at')->nullable();
            $table->string('completion_reason', 32)->nullable();
            $table->boolean('review_required')->default(false);
            $table->timestampTz('earnings_released_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'service_completed_at']);
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained('orders');
            $table->string('gateway', 16);
            $table->string('gateway_ref', 64)->nullable();      // e.g. Xendit payment_session_id
            $table->string('gateway_payment_id', 64)->nullable(); // e.g. Xendit payment_id (used for refunds)
            $table->text('checkout_url')->nullable();
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16);
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->unique(['gateway', 'gateway_ref']);
            $table->index(['status', 'created_at']);
        });

        // Webhook deliveries, deduplicated. Only identifiers and a hash are kept, not the raw body.
        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 16);
            $table->string('event_key', 150);
            $table->string('event_type', 64);
            $table->char('body_sha256', 64);
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->unique(['gateway', 'event_key']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 40)->unique();
            $table->foreignUuid('order_id')->constrained('orders');
            $table->foreignUuid('payment_transaction_id')->constrained('payment_transactions');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('professional_part_minor');
            $table->unsignedBigInteger('platform_part_minor');
            $table->string('case', 32);
            $table->string('reason', 500)->nullable();
            $table->string('status', 24);
            $table->string('gateway_ref', 64)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->string('manual_reference', 100)->nullable();
            $table->foreignUuid('requested_by')->nullable()->constrained('users');
            $table->foreignUuid('completed_by')->nullable()->constrained('users');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
            $table->index(['status']);
        });

        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('professional_id')->unique()->constrained('professional_profiles');
            $table->string('bank_code', 16);
            $table->text('account_number');      // encrypted, "finance" key ring
            $table->text('account_holder_name'); // encrypted, "finance" key ring
            $table->string('account_last4', 4);
            $table->timestampTz('changed_at');  // withdrawals wait 24 h after a change (cooling-off)
            $table->timestampsTz();
        });

        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique(); // WD-YYYYMM-XXXXXX
            $table->foreignUuid('professional_id')->constrained('professional_profiles');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('fee_minor')->default(0);
            $table->string('status', 16);
            $table->string('bank_code', 16);
            $table->text('account_number');      // encrypted snapshot at request time
            $table->text('account_holder_name'); // encrypted snapshot at request time
            $table->string('account_last4', 4);
            $table->foreignUuid('requested_by')->constrained('users');
            $table->foreignUuid('approved_by')->nullable()->constrained('users');
            $table->timestampTz('approved_at')->nullable();
            $table->foreignUuid('completed_by')->nullable()->constrained('users');
            $table->timestampTz('completed_at')->nullable();
            $table->string('bank_reference', 100)->nullable();
            $table->foreignUuid('rejected_by')->nullable()->constrained('users');
            $table->string('rejection_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['professional_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        // Status history for orders, payments, refunds and withdrawals (database-erd §1.7).
        Schema::create('payment_status_history', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 24);
            $table->uuid('subject_id');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->foreignUuid('actor_id')->nullable()->constrained('users');
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at');
            $table->index(['subject_type', 'subject_id', 'id']);
        });

        // Gateway settlements recorded by finance (money moved from the gateway balance to the bank).
        Schema::create('settlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 100)->unique();
            $table->char('currency', 3);
            $table->unsignedBigInteger('gross_minor');
            $table->unsignedBigInteger('fee_minor');
            $table->date('settled_on');
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampsTz();
        });

        if (DB::getDriverName() === 'pgsql') {
            // At most one successful payment per order; a second success is refunded automatically.
            DB::statement("CREATE UNIQUE INDEX payment_transactions_one_paid ON payment_transactions (order_id) WHERE status = 'paid'");
            DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_sum CHECK (platform_fee_minor + professional_amount_minor = gross_minor)');
            DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_refund_bounded CHECK (refunded_minor <= gross_minor + client_fee_minor)');
            DB::statement("ALTER TABLE withdrawal_requests ADD CONSTRAINT withdrawal_status_valid CHECK (status IN ('requested','approved','completed','rejected'))");
            DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT commission_bps_range CHECK (commission_bps <= 10000)');
        }
    }

    public function down(): void
    {
        foreach (['settlements', 'payment_status_history', 'withdrawal_requests', 'payout_accounts', 'refunds',
            'payment_webhook_events', 'payment_transactions', 'orders', 'commission_rules'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
