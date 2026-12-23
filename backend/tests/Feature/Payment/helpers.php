<?php

use App\Modules\Booking\Contracts\AppointmentDirectory;
use App\Modules\Identity\Models\User;
use App\Modules\Payment\Application\PaymentProcessor;
use App\Modules\Payment\Infrastructure\Gateway\FakeGateway;
use App\Modules\Payment\Models\Order;
use App\Modules\Payment\Models\PaymentTransaction;

/**
 * A held 60-minute video appointment at Rp250.000 (25 000 000 minor units) on 2 Mar 2027 02:00 UTC,
 * booked at the marketplace clock (1 Mar 2027 00:00 UTC).
 *
 * @return array{pro: array, client: User, appointment: string}
 */
function heldAppointment($test, ?array $pro = null): array
{
    $pro ??= bookableProfessional($test);
    $client = User::factory()->create();
    $id = $test->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pro['profile']->id, 'offering_id' => $pro['offering'], 'starts_at' => '2027-03-02T02:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->assertCreated()->json('data.id');

    return ['pro' => $pro, 'client' => $client, 'appointment' => $id];
}

function startCheckout($test, User $client, string $appointmentId, ?string $key = null)
{
    return $test->actingAs($client, 'sanctum')->postJson('/api/v1/appointments/'.$appointmentId.'/checkout', [], ['Idempotency-Key' => $key ?? idempotencyKey()]);
}

/** The client completes the payment page (fake gateway) and the platform processes it. */
function payFor(string $appointmentId): Order
{
    $txn = PaymentTransaction::query()->whereHas('order', fn ($q) => $q->where('appointment_id', $appointmentId))
        ->where('status', 'pending')->latest()->firstOrFail();
    FakeGateway::complete((string) $txn->gateway_ref);
    app(PaymentProcessor::class)->sync($txn);

    return Order::query()->where('appointment_id', $appointmentId)->firstOrFail();
}

/** Held → checkout → paid → confirmed. */
function paidAppointment($test, ?array $pro = null): array
{
    $setup = heldAppointment($test, $pro);
    startCheckout($test, $setup['client'], $setup['appointment'])->assertCreated();
    $setup['order'] = payFor($setup['appointment']);

    return $setup;
}

function completeSession(array $setup, string $reason = 'completed'): void
{
    app(AppointmentDirectory::class)->markCompleted($setup['appointment'], $setup['pro']['user']->id, $reason);
}
