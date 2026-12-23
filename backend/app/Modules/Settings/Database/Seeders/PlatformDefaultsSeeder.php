<?php

declare(strict_types=1);

namespace App\Modules\Settings\Database\Seeders;

use App\Modules\Settings\Models\FeatureFlag;
use App\Modules\Settings\Models\SystemSetting;
use Illuminate\Database\Seeder;

/**
 * Reference defaults from approved decisions. Uses firstOrCreate so admin changes are never overwritten.
 */
final class PlatformDefaultsSeeder extends Seeder
{
    /** @var array<string, array{0: bool, 1: string}> MVP scope, DL-001 */
    private const FLAGS = [
        'consultation.chat' => [true, 'DL-001: chat consultations in MVP'],
        'consultation.voice' => [true, 'DL-001: voice consultations in MVP'],
        'consultation.video' => [true, 'DL-001: video consultations in MVP'],
        'consultation.instant' => [false, 'DL-001: instant consultation deferred'],
        'professional_category.psychologist' => [true, 'DL-001'],
        'professional_category.counselor' => [true, 'DL-001'],
        'professional_category.psychiatrist' => [false, 'DL-001: psychiatrists deferred pending legal review'],
        'users.minors' => [false, 'DL-001: 18+ only; guardian flow deferred'],
        'payments.wallet' => [false, 'Deferred: requires licensed partner and legal review'],
        'payments.packages' => [false, 'Deferred: legal review'],
        'payments.subscription' => [false, 'Deferred: legal review'],
        'community.forum' => [false, 'Deferred: needs active moderation team'],
        'content.video' => [false, 'Deferred'],
        'safety.on_duty_escalation' => [false, 'SAF-07: only when an on-duty professional actually exists'],
        // DL-004 / D-08: stays OFF until a licensed Clinical Lead approves the crisis procedures.
        // While OFF, critical test #16 is not passed and consultations must not reach real users.
        'safety.procedures_approved' => [false, 'D-08: crisis procedures not yet approved by a Clinical Lead'],
    ];

    public function run(): void
    {
        foreach (self::FLAGS as $key => [$enabled, $description]) {
            FeatureFlag::query()->firstOrCreate(['key' => $key, 'country_code' => null], compact('enabled', 'description'));
        }

        $settings = [
            ['settlement.dispute_window_days', 'ID', 3, 'DL-002 / D-16'],
            ['booking.hold_minutes', null, 10, 'Slot hold before payment (application-architecture §3.1)'],
            ['payments.fee_bearer', 'ID', [
                'qris' => 'platform',
                'virtual_account' => 'platform',
                'card' => 'client',
                'international' => 'client',
                'ewallet' => null, // D-21 pending: payments must refuse methods with an undecided bearer
            ], 'DL-002 / D-05; e-wallet pending D-21'],
            ['booking.min_notice_minutes', null, 120, 'Earliest bookable start from now (assumption, PO to confirm)'],
            ['booking.reschedule_min_hours', null, 24, 'Latest reschedule, hours before the current start (DL-007, assumption)'],
            ['booking.reschedule_max', null, 1, 'Reschedules allowed per appointment (assumption)'],
            ['account.deletion_grace_days', null, 14, 'Grace period before an account is anonymised (DL-007)'],
            ['booking.max_advance_days', null, 60, 'Booking horizon (assumption)'],
            ['booking.slot_step_minutes', null, 30, 'Grid for generated start times'],
            ['booking.allowed_durations', null, [30, 45, 60, 90], 'Session lengths a professional may offer'],
            ['pricing.min_price_minor', 'ID', 5000000, 'Rp50.000 (ISO minor units; assumption)'],
            ['pricing.max_price_minor', 'ID', 500000000, 'Rp5.000.000 (ISO minor units; assumption)'],
            ['consultation.join_early_minutes', null, 10, 'Room opens this many minutes before the start (assumption)'],
            ['consultation.join_grace_minutes', null, 15, 'Room stays open this many minutes after the end (assumption)'],
            // DL-005 (D-07, D-17): assumptions until approved by the PO and the Clinical Lead / finance.
            ['break_glass.grant_minutes', null, 60, 'DL-006: break-glass access lasts this long after approval'],
            ['reviews.window_days', null, 14, 'DL-006: a client can review up to this many days after the session'],
            ['refund.full_refund_hours', null, 24, 'Client cancels at least this many hours before start → 100 % refund'],
            ['refund.late_cancel_percent', null, 50, 'Refund % when the client cancels later than that'],
            ['withdrawals.min_minor', 'ID', 10000000, 'Rp100.000 minimum withdrawal (D-17)'],
            ['withdrawals.free_per_days', 'ID', 7, 'One withdrawal per this many days; the fee for extra ones is undecided, so they are refused'],
            ['withdrawals.cooling_off_hours', 'ID', 24, 'Wait after a payout account change (payment-and-commission §6)'],
            ['app.min_supported_version', null, ['android' => '0.1.0', 'ios' => '0.1.0'], 'Forced-update threshold'],
        ];

        foreach ($settings as [$key, $country, $value, $description]) {
            SystemSetting::query()->firstOrCreate(['key' => $key, 'country_code' => $country], compact('value', 'description'));
        }
    }
}
