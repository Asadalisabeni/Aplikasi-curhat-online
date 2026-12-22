<?php

use App\Modules\Booking\Application\AppointmentBooking;
use App\Modules\Booking\Models\Appointment;
use App\Modules\Consultation\Infrastructure\Rtc\Hs256Jwt;
use App\Modules\Identity\Models\User;

/** Test-only LiveKit credentials (never real). */
function fakeLiveKit(): void
{
    config([
        'consultation.livekit.url' => 'wss://rtc.test.invalid',
        'consultation.livekit.api_key' => 'APItestkey',
        'consultation.livekit.api_secret' => 'test-secret-not-real-0123456789abcdef',
    ]);
}

/**
 * A confirmed appointment at 2027-03-02 02:00–03:00 UTC (60 min) or 02:00–02:30 (chat, 30 min),
 * confirmed through the dev/staging path because payments do not exist yet.
 *
 * @return array{pro: array, client: User, appointment: Appointment}
 */
function confirmedConsultation($test, string $method = 'chat'): array
{
    $pro = bookableProfessional($test, offerings: [
        ['method' => 'video', 'duration_min' => 60, 'price_minor' => 25000000],
        ['method' => 'voice', 'duration_min' => 60, 'price_minor' => 20000000],
        ['method' => 'chat', 'duration_min' => 30, 'price_minor' => 10000000],
    ]);
    $client = User::factory()->create();
    $id = $test->actingAs($client, 'sanctum')->postJson('/api/v1/appointments', [
        'professional_id' => $pro['profile']->id,
        'offering_id' => $pro['profile']->offerings()->where('method', $method)->value('id'),
        'starts_at' => '2027-03-02T02:00:00Z',
    ], ['Idempotency-Key' => idempotencyKey()])->assertCreated()->json('data.id');

    $appointment = app(AppointmentBooking::class)->confirmForTesting(Appointment::query()->findOrFail($id));

    return ['pro' => $pro, 'client' => $client, 'appointment' => $appointment];
}

function consultationUrl(Appointment $a, string $suffix = ''): string
{
    return '/api/v1/consultations/'.$a->id.$suffix;
}

/** Signs a LiveKit-style webhook for the fake credentials. */
function liveKitWebhookHeaders(string $body): array
{
    $jwt = Hs256Jwt::encode([
        'iss' => 'APItestkey',
        'nbf' => time() - 5,
        'exp' => time() + 300,
        'sha256' => base64_encode(hash('sha256', $body, true)),
    ], 'test-secret-not-real-0123456789abcdef');

    return ['Authorization' => $jwt, 'Content-Type' => 'application/webhook+json'];
}
