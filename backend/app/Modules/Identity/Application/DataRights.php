<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Contracts\AuditLogger;
use App\Modules\Identity\Domain\UserStatus;
use App\Modules\Identity\Models\AccountDeletionRequest;
use App\Modules\Identity\Models\DataExportRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Contracts\Notifier;
use App\Modules\Settings\Contracts\Settings;
use App\Shared\Exceptions\DomainProblem;
use App\Shared\Outbox\Outbox;
use App\Shared\Privacy\PersonalDataContributor;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Data subject rights (PRV-04/05, DL-007): a machine-readable export, and account deletion with a grace
 * period followed by anonymisation. Data under a retention duty (ledger and payments, consultation and
 * clinical records, audit log, consent history) is kept until the retention periods (D-12) are decided.
 */
final class DataRights
{
    public const EXPORT_OUTBOX = 'identity.data_export.build';

    public const EXPORT_DAYS = 7;

    public function __construct(
        private readonly Outbox $outbox,
        private readonly Notifier $notifier,
        private readonly Settings $settings,
        private readonly TokenService $tokens,
        private readonly AuditLogger $audit,
    ) {}

    /** @return iterable<PersonalDataContributor> */
    private function contributors(): iterable
    {
        return app()->tagged(PersonalDataContributor::TAG);
    }

    public function requestExport(User $user): DataExportRequest
    {
        return DB::transaction(function () use ($user): DataExportRequest {
            $recent = DataExportRequest::query()->where('user_id', $user->id)->where('created_at', '>', now()->subDay())->lockForUpdate()->exists();
            if ($recent) {
                throw new DomainProblem('export-too-soon', __('identity.export_too_soon'), 429);
            }
            $request = DataExportRequest::query()->create(['user_id' => $user->id, 'status' => 'pending']);
            $this->outbox->record(self::EXPORT_OUTBOX, ['request_id' => $request->id]);
            $this->audit->record('privacy.export_requested', $user->id, 'user', $user->id, ['request_id' => $request->id]);

            return $request;
        });
    }

    /** Outbox handler: builds the file (encrypted at rest) and tells the user. */
    public function buildExport(string $requestId): void
    {
        $request = DataExportRequest::query()->find($requestId);
        if ($request === null || $request->status !== 'pending') {
            return;
        }
        $data = ['generated_at' => now()->toIso8601String(), 'user_id' => $request->user_id, 'format_version' => 1,
            'not_included' => __('identity.export_not_included')];
        foreach ($this->contributors() as $contributor) {
            $data[$contributor->section()] = $contributor->export($request->user_id);
        }
        $path = 'data-exports/'.$request->id.'.json.enc';
        Storage::disk('local')->put($path, Crypt::encryptString((string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
        DB::transaction(function () use ($request, $path): void {
            $request->forceFill(['status' => 'ready', 'file_path' => $path, 'ready_at' => now(), 'expires_at' => now()->addDays(self::EXPORT_DAYS)])->save();
            $this->notifier->notify($request->user_id, 'data_export.ready', 'data-export:'.$request->id, [], ['export_id' => $request->id]);
        });
    }

    /** The decrypted JSON, for the owner only, while the link is valid. */
    public function download(User $user, string $requestId): string
    {
        $request = DataExportRequest::query()->where('user_id', $user->id)->whereKey($requestId)->first();
        if ($request === null || $request->status !== 'ready' || $request->file_path === null || $request->expires_at?->isPast()) {
            throw new DomainProblem('not-found', __('problems.not_found'), 404);
        }
        $request->forceFill(['downloaded_at' => now()])->save();
        $this->audit->record('privacy.export_downloaded', $user->id, 'user', $user->id, ['request_id' => $request->id]);

        return Crypt::decryptString((string) Storage::disk('local')->get($request->file_path));
    }

    /** Daily: removes expired export files. */
    public function expireExports(): int
    {
        $count = 0;
        foreach (DataExportRequest::query()->where('status', 'ready')->where('expires_at', '<', now())->get() as $request) {
            if ($request->file_path !== null) {
                Storage::disk('local')->delete($request->file_path);
            }
            $request->forceFill(['status' => 'expired', 'file_path' => null])->save();
            $count++;
        }

        return $count;
    }

    /** @return list<string> */
    public function deletionBlockers(User $user): array
    {
        $reasons = [];
        foreach ($this->contributors() as $contributor) {
            array_push($reasons, ...$contributor->deletionBlockers($user->id));
        }

        return $reasons;
    }

    /** Re-authenticated request: the account is closed at once and anonymised after the grace period. */
    public function requestDeletion(User $user, string $password): AccountDeletionRequest
    {
        if (! Hash::check($password, $user->password)) {
            throw new DomainProblem('invalid-credentials', __('problems.invalid_credentials'), 401);
        }
        if ($user->isStaff()) {
            throw new DomainProblem('staff-account', __('identity.deletion_staff'), 409);
        }
        $blockers = $this->deletionBlockers($user);
        if ($blockers !== []) {
            throw new DomainProblem('deletion-blocked', __('identity.deletion_blocked'), 409, null, ['blockers' => $blockers]);
        }
        $days = (int) $this->settings->get('account.deletion_grace_days', $user->country_code, 14);

        $request = DB::transaction(function () use ($user, $days): AccountDeletionRequest {
            $request = AccountDeletionRequest::query()->create(['user_id' => $user->id, 'status' => 'pending', 'due_at' => now()->addDays($days)]);
            $user->forceFill(['status' => UserStatus::PendingDeletion])->save();
            $this->audit->record('privacy.deletion_requested', $user->id, 'user', $user->id, ['due_at' => $request->due_at->toIso8601String()]);
            $this->notifier->notify($user->id, 'account.deletion_requested', 'account-deletion:'.$request->id, ['due_at' => $request->due_at->toIso8601String()]);

            return $request;
        });
        $this->tokens->revokeAllForUser($user, 'account_deletion_requested');

        return $request;
    }

    /** During the grace period, with email and password (the account can no longer sign in). */
    public function cancelDeletion(string $email, string $password): bool
    {
        $user = User::query()->where('email', User::normalizeEmail($email))->first();
        $ok = Hash::check($password, $user->password ?? Hash::make('timing-equaliser'));
        if ($user === null || ! $ok || $user->status !== UserStatus::PendingDeletion) {
            return false;
        }

        return DB::transaction(function () use ($user): bool {
            $request = AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'pending')->lockForUpdate()->first();
            if ($request === null) {
                return false;
            }
            $request->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            $user->forceFill(['status' => UserStatus::Active])->save();
            $this->audit->record('privacy.deletion_cancelled', $user->id, 'user', $user->id);

            return true;
        });
    }

    /** Scheduler: anonymise accounts whose grace period ended. */
    public function processDueDeletions(): int
    {
        $count = 0;
        foreach (AccountDeletionRequest::query()->where('status', 'pending')->where('due_at', '<=', now())->pluck('id') as $id) {
            try {
                DB::transaction(function () use ($id, &$count): void {
                    $request = AccountDeletionRequest::query()->lockForUpdate()->find($id);
                    $user = $request === null ? null : User::query()->lockForUpdate()->find($request->user_id);
                    if ($request === null || $request->status !== 'pending' || $user === null || $user->status !== UserStatus::PendingDeletion) {
                        return;
                    }
                    foreach ($this->contributors() as $contributor) {
                        $contributor->erase($user->id);
                    }
                    $this->anonymise($user);
                    $request->forceFill(['status' => 'completed', 'completed_at' => now()])->save();
                    $this->audit->record('privacy.account_anonymised', null, 'user', $user->id);
                    $count++;
                });
            } catch (Throwable $e) {
                report($e); // retried on the next run
            }
        }

        return $count;
    }

    private function anonymise(User $user): void
    {
        $user->forceFill([
            'email' => 'deleted+'.$user->id.'@invalid.example',
            'phone_e164' => null, 'phone_verified_at' => null, 'email_verified_at' => null,
            'password' => Hash::make(Str::random(64)),
            'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
            'remember_token' => null, 'last_login_at' => null,
            'status' => UserStatus::Deleted,
        ])->save();
        $user->profile?->forceFill(['display_name' => 'Deleted user', 'pseudonym' => null, 'date_of_birth' => '1900-01-01'])->save();
        $user->refreshTokens()->delete();
        $user->tokens()->delete();
        $user->syncRoles([]);
        $files = DataExportRequest::query()->where('user_id', $user->id)->whereNotNull('file_path')->pluck('file_path');
        foreach ($files as $path) {
            Storage::disk('local')->delete((string) $path);
        }
        DataExportRequest::query()->where('user_id', $user->id)->update(['file_path' => null, 'status' => 'expired']);
    }
}
