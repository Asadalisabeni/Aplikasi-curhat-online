<?php

declare(strict_types=1);

namespace App\Modules\Professional\Http\Controllers;

use App\Modules\Professional\Domain\ConsultationMethod;
use App\Modules\Professional\Domain\VerificationStatus;
use App\Modules\Professional\Http\Resources\PublicProfessionalResource;
use App\Modules\Professional\Models\ProfessionalCategory;
use App\Modules\Professional\Models\ProfessionalProfile;
use App\Modules\Professional\Models\Specialization;
use App\Modules\Review\Contracts\ReviewStats;
use App\Modules\Settings\Contracts\FeatureFlags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Public discovery. Only verified professionals who accept bookings, in open categories, are listed.
 */
final class DiscoveryController
{
    public function __construct(private readonly FeatureFlags $flags, private readonly ReviewStats $ratings) {}

    /** Search and filter professionals. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $f = $request->validate([
            'country' => ['sometimes', 'string', 'size:2'],
            'q' => ['sometimes', 'string', 'min:2', 'max:100'],
            'category' => ['sometimes', 'string', 'max:40'],
            'specialization' => ['sometimes', 'string', 'max:60'],
            'method' => ['sometimes', Rule::enum(ConsultationMethod::class)],
            'language' => ['sometimes', 'string', 'size:2'],
            'min_price' => ['sometimes', 'integer', 'min:0'],
            'max_price' => ['sometimes', 'integer', 'min:0'],
            'sort' => ['sometimes', Rule::in(['recommended', 'price_asc', 'price_desc', 'experience'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $country = strtoupper($f['country'] ?? 'ID');

        $query = $this->listable($country)->with(['category', 'specializations', 'offerings']);

        if (isset($f['category'])) {
            $query->where('category_code', $f['category']);
        }
        if (isset($f['specialization'])) {
            $query->whereHas('specializations', fn (Builder $q) => $q->where('specializations.code', $f['specialization']));
        }
        if (isset($f['language'])) {
            $query->whereJsonContains('languages', strtolower($f['language']));
        }
        if (isset($f['q'])) {
            $like = '%'.addcslashes(mb_strtolower($f['q']), '%_\\').'%';
            $op = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(fn (Builder $q) => $q->where('public_name', $op, $like)->orWhere('bio', $op, $like));
        }

        // Offering-level filters must match the same offering (method + price together).
        $offeringFilter = function ($q) use ($f): void {
            $q->where('active', true);
            if (isset($f['method'])) {
                $q->where('method', $f['method']);
            }
            if (isset($f['min_price'])) {
                $q->where('price_minor', '>=', $f['min_price']);
            }
            if (isset($f['max_price'])) {
                $q->where('price_minor', '<=', $f['max_price']);
            }
        };
        $query->whereHas('offerings', $offeringFilter);

        $minPrice = DB::table('service_offerings')->selectRaw('min(price_minor)')
            ->whereColumn('service_offerings.professional_id', 'professional_profiles.id')->where('active', true);

        match ($f['sort'] ?? 'recommended') {
            'price_asc' => $query->orderBy($minPrice, 'asc'),
            'price_desc' => $query->orderBy($minPrice, 'desc'),
            'experience' => $query->orderByDesc('years_experience'),
            // No ratings yet (Review module, later phase): newest verified first, stable by id.
            default => $query->orderByDesc('verified_at'),
        };
        $query->orderBy('professional_profiles.id');

        $page = $query->paginate((int) ($f['per_page'] ?? 20))->withQueryString();
        $request->attributes->set(PublicProfessionalResource::RATINGS, $this->ratings->forProfessionals(collect($page->items())->pluck('id')->all()));

        return PublicProfessionalResource::collection($page);
    }

    public function show(Request $request, string $professionalId): PublicProfessionalResource
    {
        $country = strtoupper((string) $request->query('country', 'ID'));
        $profile = $this->listable($country)->with(['category', 'specializations', 'offerings'])->findOrFail($professionalId);

        $request->attributes->set(PublicProfessionalResource::RATINGS, $this->ratings->forProfessionals([$profile->id]));

        return PublicProfessionalResource::make($profile);
    }

    /** Categories open in the country. */
    public function categories(Request $request): JsonResponse
    {
        $country = strtoupper((string) $request->query('country', 'ID'));
        $locale = app()->getLocale();

        return new JsonResponse(['data' => ProfessionalCategory::query()->orderBy('sort')->get()
            ->filter(fn (ProfessionalCategory $c) => $this->flags->enabled('professional_category.'.$c->code, $country))
            ->map(fn (ProfessionalCategory $c) => ['code' => $c->code, 'name' => $c->name($locale)])->values()]);
    }

    public function specializations(): JsonResponse
    {
        $locale = app()->getLocale();

        return new JsonResponse(['data' => Specialization::query()->where('is_active', true)->orderBy('code')->get()
            ->map(fn (Specialization $s) => ['code' => $s->code, 'name' => $s->name($locale)])->values()]);
    }

    /** @return Builder<ProfessionalProfile> */
    private function listable(string $country): Builder
    {
        $openCategories = ProfessionalCategory::query()->pluck('code')
            ->filter(fn (string $c) => $this->flags->enabled('professional_category.'.$c, $country))->values()->all();
        $openMethods = array_values(array_filter(
            array_map(fn (ConsultationMethod $m) => $m->value, ConsultationMethod::cases()),
            fn (string $m) => $this->flags->enabled('consultation.'.$m, $country),
        ));

        return ProfessionalProfile::query()
            ->where('country_code', $country)
            ->where('verification_status', VerificationStatus::Verified->value)
            ->where('accepting_bookings', true)
            ->whereIn('category_code', $openCategories)
            ->whereHas('offerings', fn ($q) => $q->where('active', true)->whereIn('method', $openMethods));
    }
}
