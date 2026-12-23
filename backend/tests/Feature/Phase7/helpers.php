<?php

use App\Modules\Booking\Models\Appointment;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;

/**
 * A chat session (2 Mar 2027 02:00–02:30 UTC) with one message each way, a clinical note and a summary.
 * Leaves the clock at 02:10 UTC with the session still open.
 *
 * @return array{pro: array, client: User, appointment: Appointment, session: string}
 */
function sessionWithClinicalData($test): array
{
    $test->travelTo(marketplaceNow());
    $s = confirmedConsultation($test, 'chat');
    $test->travelTo('2027-03-02T02:00:00Z');
    $s['session'] = $test->actingAs($s['client'], 'sanctum')->postJson(consultationUrl($s['appointment'], '/join'))->assertOk()->json('data.session_id');
    $test->postJson(consultationUrl($s['appointment'], '/messages'), ['client_message_id' => (string) Str::uuid(), 'body' => 'Pesan rahasia klien'])->assertCreated();
    $test->actingAs($s['pro']['user'], 'sanctum')->postJson(consultationUrl($s['appointment'], '/join'))->assertOk();
    $test->postJson(consultationUrl($s['appointment'], '/messages'), ['client_message_id' => (string) Str::uuid(), 'body' => 'Balasan profesional'])->assertCreated();
    $test->putJson('/api/v1/pro/sessions/'.$s['session'].'/note', ['body' => 'Catatan klinis rahasia'])->assertOk();
    $test->putJson('/api/v1/pro/sessions/'.$s['session'].'/summary', ['body' => 'Ringkasan sesi'])->assertOk();
    $test->travelTo('2027-03-02T02:10:00Z');

    return $s;
}

/** Ends the session as completed (02:30 UTC). */
function completeConsultation($test, array $s): void
{
    $test->travelTo('2027-03-02T02:30:00Z');
    $test->actingAs($s['pro']['user'], 'sanctum')->postJson(consultationUrl($s['appointment'], '/end'), ['reason' => 'completed'])->assertOk();
}
