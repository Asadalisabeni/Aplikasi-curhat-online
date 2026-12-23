<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Application\DataRights;
use App\Modules\Identity\Models\DataExportRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** PRV-04/05: copy of my data, and deleting my account. */
final class DataRightsController
{
    public function __construct(private readonly DataRights $rights) {}

    public function requestExport(Request $request): JsonResponse
    {
        $export = $this->rights->requestExport($this->user($request));

        return new JsonResponse(['data' => $this->exportView($export)], 202);
    }

    public function exports(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => DataExportRequest::query()->where('user_id', $this->user($request)->id)
            ->orderByDesc('created_at')->limit(10)->get()->map(fn ($e) => $this->exportView($e))->values()]);
    }

    public function download(Request $request, string $exportId): Response
    {
        return new Response($this->rights->download($this->user($request), $exportId), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="my-data.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** What happens if I delete my account: blockers, grace period, and what is kept and why. */
    public function deletionInfo(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => [
            'blockers' => $this->rights->deletionBlockers($this->user($request)),
            'retained' => $this->retainedNotice(),
        ]]);
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);
        $deletion = $this->rights->requestDeletion($this->user($request), $data['password']);

        return new JsonResponse(['data' => ['status' => 'pending', 'due_at' => $deletion->due_at->toIso8601String(), 'retained' => $this->retainedNotice()]], 202);
    }

    /** Public: the account can no longer sign in, so it proves ownership with email and password. */
    public function cancelDeletion(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:254'], 'password' => ['required', 'string', 'max:200']]);
        // Same answer either way, so the endpoint does not reveal which accounts are pending deletion.
        $this->rights->cancelDeletion($data['email'], $data['password']);

        return new JsonResponse(['status' => 'processed_if_pending'], 202);
    }

    /** What is kept after deletion and why (a plain string in the API docs, translated at runtime). */
    private function retainedNotice(): string
    {
        $text = app('translator')->get('identity.deletion_retained');

        return is_string($text) ? $text : '';
    }

    /** @return array<string, mixed> */
    private function exportView(DataExportRequest $e): array
    {
        return ['id' => $e->id, 'status' => $e->status, 'requested_at' => $e->created_at->toIso8601String(),
            'ready_at' => $e->ready_at?->toIso8601String(), 'expires_at' => $e->expires_at?->toIso8601String()];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
