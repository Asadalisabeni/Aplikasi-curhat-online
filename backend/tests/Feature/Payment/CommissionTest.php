<?php

// Critical business test #8: the 10:90 commission is computed correctly.

use App\Modules\Identity\Models\User;
use App\Modules\Payment\Application\CommissionRules;
use App\Modules\Payment\Domain\Commission;
use App\Modules\Payment\Models\CommissionRule;
use App\Modules\Payment\Models\Order;
use App\Shared\Exceptions\DomainProblem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

it('splits 10:90 with the documented examples (#8)', function () {
    // payment-and-commission §4, amounts in IDR minor units (×100).
    expect(Commission::split(10000000, 1000))->toBe(['platform' => 1000000, 'professional' => 9000000]) // Rp100.000
        ->and(Commission::split(25000000, 1000))->toBe(['platform' => 2500000, 'professional' => 22500000])
        ->and(Commission::split(9999500, 1000))->toBe(['platform' => 999950, 'professional' => 8999550])
        ->and(Commission::split(15, 1000))->toBe(['platform' => 2, 'professional' => 13]) // 1.5 → 2 (half up)
        ->and(Commission::split(14, 1000))->toBe(['platform' => 1, 'professional' => 13])
        ->and(Commission::split(0, 1000))->toBe(['platform' => 0, 'professional' => 0]);
});

it('always sums exactly to the gross amount (property test, 5 000 random cases)', function () {
    mt_srand(20261223);
    for ($i = 0; $i < 5000; $i++) {
        $gross = mt_rand(0, 2_000_000_000);
        $bps = mt_rand(0, 10000);
        $s = Commission::split($gross, $bps);
        expect($s['platform'] + $s['professional'])->toBe($gross)
            ->and($s['platform'])->toBeGreaterThanOrEqual(0)
            ->and(abs($s['platform'] * 10000 - $gross * $bps))->toBeLessThanOrEqual(5000);
    }
});

it('rejects impossible inputs', function () {
    expect(fn () => Commission::split(-1, 1000))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Commission::split(100, 10001))->toThrow(InvalidArgumentException::class);
});

describe('at checkout', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->travelTo(marketplaceNow());
    });

    it('snapshots the approved 10 % rule on the order (#8)', function () {
        $s = heldAppointment($this);
        startCheckout($this, $s['client'], $s['appointment'])->assertCreated()->assertJsonPath('data.amount_minor', 25000000);

        expect(Order::query()->sole())
            ->gross_minor->toBe(25000000)
            ->commission_bps->toBe(1000)
            ->platform_fee_minor->toBe(2500000)
            ->professional_amount_minor->toBe(22500000);
    });

    it('keeps the snapshot when the rule changes later', function () {
        $s = heldAppointment($this);
        startCheckout($this, $s['client'], $s['appointment'])->assertCreated();

        $finance = User::factory()->create()->assignRole('finance_admin');
        $approver = User::factory()->create()->assignRole('super_admin');
        $rule = app(CommissionRules::class)->propose('ID', null, 1500, CarbonImmutable::now()->addMinute(), 'Uji perubahan komisi', $finance->id);
        app(CommissionRules::class)->decide($rule, $approver->id, true);
        $this->travel(2)->minutes();

        expect(Order::query()->sole()->commission_bps)->toBe(1000)
            ->and(app(CommissionRules::class)->active('ID', 'psychologist')?->commission_bps)->toBe(1500);
    });

    it('prefers a category rule over the country rule', function () {
        CommissionRule::query()->create([
            'country_code' => 'ID', 'category_code' => 'psychologist', 'commission_bps' => 800,
            'effective_from' => now()->subDay(), 'status' => 'approved',
        ]);
        $s = heldAppointment($this);
        startCheckout($this, $s['client'], $s['appointment'])->assertCreated();

        expect(Order::query()->sole())->commission_bps->toBe(800)->platform_fee_minor->toBe(2000000);
    });

    it('refuses checkout when no approved rule exists (fails closed)', function () {
        CommissionRule::query()->update(['status' => 'rejected']);
        $s = heldAppointment($this);

        startCheckout($this, $s['client'], $s['appointment'])->assertStatus(503);
        expect(Order::query()->count())->toBe(0);
    });
});

it('requires a second person to approve a commission change (four-eyes)', function () {
    $finance = User::factory()->create()->assignRole('finance_admin');
    $rule = app(CommissionRules::class)->propose('ID', null, 1200, CarbonImmutable::now()->addDay(), 'Usulan uji', $finance->id);

    expect(fn () => app(CommissionRules::class)->decide($rule, $finance->id, true))->toThrow(DomainProblem::class)
        ->and($finance->can('decide', $rule))->toBeFalse()
        ->and(User::factory()->create()->assignRole('super_admin')->can('decide', $rule))->toBeTrue()
        ->and(User::factory()->create()->assignRole('admin')->can('decide', $rule))->toBeFalse();
});
