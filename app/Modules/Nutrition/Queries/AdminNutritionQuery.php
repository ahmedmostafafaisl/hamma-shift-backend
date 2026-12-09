<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Queries;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Shared\Search\ArabicSearchNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Dashboard tables (ADR-005 page pagination). */
final readonly class AdminNutritionQuery
{
    public function __construct(private ArabicSearchNormalizer $normalizer) {}

    /**
     * Every item of an outlet, archived included when asked, with current and pending values.
     *
     * @return LengthAwarePaginator<int, MenuItem>
     */
    public function menuItems(string $outletId, ?string $q, bool $withArchived, int $perPage): LengthAwarePaginator
    {
        $query = MenuItem::query()
            ->where('outlet_id', $outletId)
            ->with(['currentNutrition', 'pendingNutrition', 'media'])
            ->orderBy('position')
            ->orderBy('id');

        if ($withArchived) {
            $query->withTrashed();
        }

        if ($q !== null && $q !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->normalizer->normalize($q)).'%';
            $query->where(fn (Builder $w) => $w->where('search_ar', 'like', $like)->orWhere('search_en', 'like', $like)->orWhere('external_ref', $q));
        }

        return $query->paginate($perPage);
    }

    /** @return LengthAwarePaginator<int, Product> */
    public function products(?string $q, bool $withArchived, int $perPage): LengthAwarePaginator
    {
        $query = Product::query()->with(['currentNutrition', 'pendingNutrition'])->latest('id');

        if ($withArchived) {
            $query->withTrashed();
        }

        if ($q !== null && $q !== '') {
            $digits = preg_replace('/\D/', '', $q);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $query->where(function (Builder $w) use ($digits, $like): void {
                $w->where('name->ar', 'like', $like)->orWhere('name->en', 'like', $like);

                if (is_string($digits) && $digits !== '') {
                    $w->orWhere('gtin', 'like', '%'.$digits.'%');
                }
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * Decision N7: pending submissions, oldest first; the reviewer's own are hidden.
     *
     * @param  array{outlet?: string, source?: string, submitted_via?: string}  $filters
     * @return LengthAwarePaginator<int, NutritionSubmission>
     */
    public function queue(User $reviewer, array $filters, int $perPage): LengthAwarePaginator
    {
        $query = NutritionSubmission::query()
            ->where('status', SubmissionStatus::Pending->value)
            ->where(fn (Builder $w) => $w->whereNull('submitted_by')->orWhere('submitted_by', '!=', $reviewer->id))
            ->with(['media', 'subject' => fn (MorphTo $m) => $m->morphWith([MenuItem::class => ['currentNutrition'], Product::class => ['currentNutrition']])])
            ->orderBy('id');

        if (isset($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        if (isset($filters['submitted_via'])) {
            $query->where('submitted_via', $filters['submitted_via']);
        }

        if (isset($filters['outlet'])) {
            $query->whereHasMorph('subject', [MenuItem::class], fn (Builder $s) => $s->where('outlet_id', $filters['outlet']));
        }

        return $query->paginate($perPage);
    }

    /** @return LengthAwarePaginator<int, NutritionSubmission> */
    public function history(string $type, string $id, int $perPage): LengthAwarePaginator
    {
        return NutritionSubmission::query()
            ->where('subject_type', $type)
            ->where('subject_id', $id)
            ->with('media')
            ->latest('id')
            ->paginate($perPage);
    }
}
