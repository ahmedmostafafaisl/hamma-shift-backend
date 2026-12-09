<?php

declare(strict_types=1);

namespace App\Modules\Geography\Actions;

use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Services\GeographyAudit;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** POST /admin/points-of-interest and PATCH /admin/points-of-interest/{id}. */
final readonly class SavePointOfInterest
{
    public function __construct(private GeographyAudit $audit) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, ?PointOfInterest $point, array $attributes): PointOfInterest
    {
        $point ??= new PointOfInterest;

        DB::transaction(function () use ($actor, $point, $attributes): void {
            $event = $point->exists ? 'point_of_interest.updated' : 'point_of_interest.created';
            $point->fill($attributes)->save();
            $this->audit->record($actor, $point, $event, array_keys($attributes));
        });

        return $point->refresh();
    }
}
