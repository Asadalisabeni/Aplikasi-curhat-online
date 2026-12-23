<?php

// Phase 7 exit gate: the permission matrix is tested automatically (roadmap; security-architecture §3).
// The same matrix is documented in docs/03-security/permission-matrix.md. Changing one means changing both.

use App\Modules\Identity\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Identity\Domain\RoleName;
use App\Modules\Identity\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** Admin resource → roles that may open it. Every other role must be refused. */
const ADMIN_MATRIX = [
    'AppointmentResource' => ['admin', 'customer_support'],
    'ArticleResource' => ['admin'],
    'AuditLogResource' => ['super_admin'],
    'BreakGlassGrantResource' => ['clinical_safety_officer', 'super_admin'],
    'CommissionRuleResource' => ['finance_admin', 'super_admin'],
    'EmergencyResourceResource' => ['clinical_safety_officer'],
    'FeatureFlagResource' => ['admin', 'super_admin'],
    'LedgerAccountResource' => ['finance_admin'],
    'NotificationTemplateResource' => ['admin', 'super_admin'],
    'OrderResource' => ['finance_admin'],
    'ProfessionalResource' => ['verification_officer'],
    'RefundResource' => ['finance_admin'],
    'ReviewResource' => ['moderator'],
    'SafetyIncidentResource' => ['clinical_safety_officer'],
    'SettlementResource' => ['finance_admin'],
    'SystemSettingResource' => ['admin', 'super_admin'],
    'UserResource' => ['admin', 'customer_support', 'super_admin'],
    'WithdrawalResource' => ['finance_admin'],
];

/**
 * Direct edits allowed in the panel (everything else changes only through dedicated, audited actions).
 * Emergency contacts: reference data; an edit to name/number/hours resets the verification (SAF-02).
 * Articles: only drafts (and drafts sent back by the reviewer); reviewed text is frozen (10.1).
 */
const EDIT_EXCEPTIONS = ['EmergencyResourceResource' => ['clinical_safety_officer'], 'ArticleResource' => ['admin']];

/** Endpoints reachable without a user token, each with the reason. Anything else must answer 401. */
const PUBLIC_ROUTES = [
    'POST api/v1/auth/login', 'POST api/v1/auth/password/forgot', 'POST api/v1/auth/password/reset', 'POST api/v1/auth/refresh',
    'POST api/v1/auth/register', 'POST api/v1/auth/register/verify',                     // signing in
    'GET api/v1/categories', 'GET api/v1/specializations', 'GET api/v1/config/bootstrap', 'GET api/v1/policies',
    'GET api/v1/professionals', 'GET api/v1/professionals/{professionalId}',
    'GET api/v1/professionals/{professionalId}/availability', 'GET api/v1/professionals/{professionalId}/reviews', // public directory
    'GET api/v1/content/categories', 'GET api/v1/articles', 'GET api/v1/articles/{slug}',           // published articles
    'POST api/v1/auth/account-deletion/cancel',                                         // account cannot sign in during the grace period
    'GET api/v1/safety/resources',                                                        // crisis contacts must work logged out
    'POST api/v1/payments/xendit/webhook', 'POST api/v1/rtc/livekit/webhook',            // authenticated by signature/token
    'GET docs/api', 'GET docs/api.json',                                                  // Scramble: gated to local by viewApiDocs
];

beforeEach(fn () => Filament::setCurrentPanel(Filament::getPanel('admin')));

it('matches the admin permission matrix for every role and every resource', function () {
    $resources = collect(Filament::getPanel('admin')->getResources())->mapWithKeys(fn (string $r) => [class_basename($r) => $r]);
    expect($resources->keys()->sort()->values()->all())->toBe(collect(array_keys(ADMIN_MATRIX))->sort()->values()->all());

    $mismatches = [];
    foreach (RoleName::cases() as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role->value), 'web');
        foreach ($resources as $name => $resource) {
            $expected = in_array($role->value, ADMIN_MATRIX[$name], true);
            if ($resource::canViewAny() !== $expected) {
                $mismatches[] = "{$role->value} → {$name}: expected ".($expected ? 'allowed' : 'refused');
            }
        }
    }
    expect($mismatches)->toBe([]);
});

it('keeps non-staff and users without a role out of the admin panel', function (?string $role) {
    $user = User::factory()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
})->with(['client', 'professional', 'guardian', null]);

it('lets no role delete, and only the documented exceptions edit, records in any admin resource', function () {
    foreach (Filament::getPanel('admin')->getResources() as $resource) {
        $model = $resource::getModel();
        expect(Gate::getPolicyFor($model))->not->toBeNull("{$resource} has no policy");
        foreach (RoleName::cases() as $role) {
            $user = User::factory()->create()->assignRole($role->value);
            $record = new $model;
            expect($user->can('deleteAny', $model))->toBeFalse("{$role->value} can bulk-delete via {$resource}")
                ->and($user->can('delete', $record))->toBeFalse("{$role->value} can delete via {$resource}")
                ->and($user->can('update', $record))->toBe(in_array($role->value, EDIT_EXCEPTIONS[class_basename($resource)] ?? [], true), "{$role->value} edit rights via {$resource}");
        }
    }
});

it('gives clinical data to nobody on staff except through break-glass (#15)', function () {
    // Clinical notes, summaries and messages have no admin resource at all; incidents are the safety officer's.
    $names = collect(Filament::getPanel('admin')->getResources())->map(fn ($r) => class_basename($r::getModel()))->all();
    expect($names)->not->toContain('ClinicalNote')->not->toContain('ConsultationSummary')->not->toContain('ConsultationMessage');
});

it('requires a user token on every API route except the documented public ones', function () {
    $unexpected = [];
    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/') && ! str_starts_with($uri, 'docs/')) {
            continue;
        }
        $method = $route->methods()[0];
        $protected = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth:sanctum'));
        if (! $protected && ! in_array("{$method} {$uri}", PUBLIC_ROUTES, true)) {
            $unexpected[] = "{$method} {$uri}";
        }
    }
    expect($unexpected)->toBe([]);
});

it('answers 401 without a token on protected routes', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    ['GET', '/api/v1/me'], ['GET', '/api/v1/appointments'], ['POST', '/api/v1/appointments/00000000-0000-0000-0000-000000000000/checkout'],
    ['GET', '/api/v1/pro/earnings'], ['POST', '/api/v1/pro/withdrawals'], ['GET', '/api/v1/pro/reviews'],
    ['POST', '/api/v1/appointments/00000000-0000-0000-0000-000000000000/review'],
]);

it('seeds exactly the documented permissions per role', function () {
    $grants = (new ReflectionClassConstant(RolesAndPermissionsSeeder::class, 'GRANTS'))->getValue();
    $actual = collect($grants)->map(fn (array $ps) => collect($ps)->map(fn ($p) => $p->value)->sort()->values()->all())->sortKeys()->all();

    expect($actual)->toBe([
        'admin' => ['bookings.view', 'content.manage', 'settings.manage', 'users.suspend', 'users.view'],
        'clinical_safety_officer' => ['break_glass.request', 'incidents.review', 'safety.resources_manage'],
        'customer_support' => ['bookings.view', 'support.tickets', 'users.view'],
        'finance_admin' => ['commission.propose', 'finance.view', 'refunds.manage', 'settlements.record', 'withdrawals.approve'],
        'moderator' => ['moderation.manage'],
        'super_admin' => ['audit.view', 'break_glass.approve', 'commission.approve', 'roles.manage', 'settings.manage', 'users.view'],
        'verification_officer' => ['professionals.verify'],
    ]);
});
