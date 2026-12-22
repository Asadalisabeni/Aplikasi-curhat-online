<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Application\TokenService;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class MeController
{
    public function show(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new UserResource($user->load('profile'));
    }

    /** Active device sessions (one per refresh-token family). */
    public function devices(Request $request, TokenService $tokens): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentFamily = $tokens->familyOfAccessToken($user->currentAccessToken()->getKey());

        $active = RefreshToken::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('last_used_at')
            ->get();

        return new JsonResponse(['data' => $active->map(fn (RefreshToken $t) => [
            'id' => $t->family_id,
            'device_name' => $t->device_name,
            'last_active_at' => $t->last_used_at?->toIso8601ZuluString(),
            'current' => $t->family_id === $currentFamily,
        ])->values()]);
    }

    public function revokeDevice(Request $request, string $familyId, TokenService $tokens, AuditLogger $audit): Response
    {
        /** @var User $user */
        $user = $request->user();

        // Scoped to the caller: another user's family id simply 404s.
        abort_unless(
            RefreshToken::query()->where('user_id', $user->id)->where('family_id', $familyId)->exists(),
            404,
        );

        $tokens->revokeFamily($familyId, 'user_revoked');
        $audit->record('auth.device_revoked', $user->id, 'user', $user->id, ['family_id' => $familyId]);

        return response()->noContent();
    }
}
