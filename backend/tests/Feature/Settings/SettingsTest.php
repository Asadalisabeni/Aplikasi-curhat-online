<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Settings\Contracts\FeatureFlags;
use App\Modules\Settings\Contracts\Settings;
use Illuminate\Database\QueryException;

it('seeds MVP flags from DL-001: psychiatrists, minors and wallet are off', function () {
    $flags = app(FeatureFlags::class);

    expect($flags->enabled('professional_category.psychiatrist'))->toBeFalse()
        ->and($flags->enabled('users.minors'))->toBeFalse()
        ->and($flags->enabled('payments.wallet'))->toBeFalse()
        ->and($flags->enabled('consultation.video'))->toBeTrue();
});

it('treats unknown flags as off', function () {
    expect(app(FeatureFlags::class)->enabled('does.not.exist'))->toBeFalse();
});

it('lets a country override a global flag and audits the change', function () {
    $flags = app(FeatureFlags::class);
    $flags->set('consultation.instant', true, 'ID', null);

    expect($flags->enabled('consultation.instant', 'ID'))->toBeTrue()
        ->and($flags->enabled('consultation.instant'))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'settings.feature_flag_changed')->exists())->toBeTrue();
});

it('seeds settings from DL-002', function () {
    $settings = app(Settings::class);

    expect($settings->get('settlement.dispute_window_days', 'ID'))->toBe(3)
        ->and($settings->get('payments.fee_bearer', 'ID'))->toMatchArray(['qris' => 'platform', 'card' => 'client', 'ewallet' => null]);
});

it('falls back to the global value and refreshes cache after a change', function () {
    $settings = app(Settings::class);
    expect($settings->get('booking.hold_minutes', 'ID'))->toBe(10);

    $settings->set('booking.hold_minutes', 15, null, null);
    expect($settings->get('booking.hold_minutes', 'ID'))->toBe(15);

    $settings->set('booking.hold_minutes', 12, 'ID', null);
    expect($settings->get('booking.hold_minutes', 'ID'))->toBe(12)
        ->and($settings->get('booking.hold_minutes'))->toBe(15);
});

it('keeps one global row per key', function () {
    app(Settings::class)->set('booking.hold_minutes', 20, null, null);

    expect(DB::table('system_settings')->where('key', 'booking.hold_minutes')->whereNull('country_code')->count())->toBe(1);
});

it('enforces global-row uniqueness in the database too', function () {
    $row = ['key' => 'dup.test', 'country_code' => null, 'value' => '1', 'created_at' => now(), 'updated_at' => now()];
    DB::table('system_settings')->insert($row);

    expect(fn () => DB::table('system_settings')->insert($row))->toThrow(QueryException::class);
});

it('serves the public bootstrap config', function () {
    $data = $this->getJson('/api/v1/config/bootstrap?country=ID')->assertOk()->json('data');

    expect($data['countries'][0])->toMatchArray(['code' => 'ID', 'minimum_age' => 18, 'currency' => 'IDR'])
        ->and($data['features']['professional_category.psychiatrist'])->toBeFalse()
        ->and($data['min_supported_version']['android'])->toBe('0.1.0');
});
