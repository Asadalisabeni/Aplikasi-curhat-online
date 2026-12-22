<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Models\RefreshToken;
use App\Modules\Identity\Models\User;
use App\Shared\Exceptions\DomainProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Short-lived Sanctum access tokens + single-use rotating refresh tokens with reuse detection.
 *
 * Reusing an already-rotated refresh token is treated as theft: the whole family (device session) is revoked.
 */
final class TokenService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function issue(User $user, string $deviceName, ?string $ip, ?string $userAgent, ?string $familyId = null): TokenPair
    {
        $accessExpires = now()->addMinutes((int) config('identity.access_token_ttl_minutes'));
        $refreshExpires = now()->addDays((int) config('identity.refresh_token_ttl_days'));

        $access = $user->createToken($deviceName, ['*'], $accessExpires);
        $plainRefresh = Str::random(64);
        $familyId ??= (string) Str::uuid7();

        RefreshToken::query()->create([
            'user_id' => $user->id,
            'family_id' => $familyId,
            'token_hash' => hash('sha256', $plainRefresh),
            'access_token_id' => $access->accessToken->getKey(),
            'device_name' => $deviceName,
            'ip' => $ip,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            'expires_at' => $refreshExpires,
            'last_used_at' => now(),
        ]);

        return new TokenPair($access->plainTextToken, $accessExpires, $plainRefresh, $refreshExpires, $familyId);
    }

    public function rotate(string $plainRefresh, ?string $ip, ?string $userAgent): TokenPair
    {
        $invalid = fn () => new DomainProblem('invalid-refresh-token', __('problems.invalid_refresh_token'), 401);

        /** @var array{0: string, 1: RefreshToken|null} $outcome */
        $outcome = DB::transaction(function () use ($plainRefresh): array {
            $token = RefreshToken::query()
                ->where('token_hash', hash('sha256', $plainRefresh))
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return ['invalid', null];
            }

            if ($token->used_at !== null || $token->revoked_at !== null) {
                // Reuse of a spent token: assume compromise and kill the session family.
                if ($token->revoked_reason !== 'reuse_detected') {
                    $this->revokeFamily($token->family_id, 'reuse_detected');
                    $this->audit->record('auth.refresh_token_reuse_detected', $token->user_id, 'user', $token->user_id, [
                        'family_id' => $token->family_id,
                    ]);
                }

                return ['invalid', null];
            }

            if ($token->expires_at->isPast()) {
                return ['invalid', null];
            }

            $user = $token->user;
            if (! $user->isActive()) {
                $this->revokeFamily($token->family_id, 'account_inactive');

                return ['invalid', null];
            }

            $token->forceFill(['used_at' => now()])->save();
            PersonalAccessToken::query()->whereKey($token->access_token_id)->delete();

            return ['ok', $token];
        });

        [$status, $token] = $outcome;
        if ($status !== 'ok' || $token === null) {
            throw $invalid();
        }

        return $this->issue($token->user, $token->device_name, $ip, $userAgent, $token->family_id);
    }

    public function revokeFamily(string $familyId, string $reason): void
    {
        $tokens = RefreshToken::query()->where('family_id', $familyId)->get(['id', 'access_token_id']);

        PersonalAccessToken::query()->whereIn('id', $tokens->pluck('access_token_id')->filter())->delete();
        RefreshToken::query()->where('family_id', $familyId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
    }

    public function revokeAllForUser(User $user, string $reason): void
    {
        $user->tokens()->delete();
        RefreshToken::query()->where('user_id', $user->id)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
    }

    public function familyOfAccessToken(int|string $accessTokenId): ?string
    {
        return RefreshToken::query()->where('access_token_id', $accessTokenId)->value('family_id');
    }
}
