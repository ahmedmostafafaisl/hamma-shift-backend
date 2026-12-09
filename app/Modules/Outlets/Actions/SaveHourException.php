<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHourException;
use App\Modules\Outlets\Services\OutletAudit;
use Illuminate\Support\Facades\DB;

/** Dated hours for Ramadan, Hajj or holidays: create, update, delete. */
final readonly class SaveHourException
{
    public function __construct(private OutletAudit $audit) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, Branch $branch, ?BranchHourException $exception, array $attributes): BranchHourException
    {
        $exception ??= new BranchHourException(['branch_id' => $branch->id]);

        if (($attributes['is_closed'] ?? false) === true) {
            $attributes['hours'] = null;
        }

        DB::transaction(function () use ($actor, $branch, $exception, $attributes): void {
            $event = $exception->exists ? 'branch.hour_exception_updated' : 'branch.hour_exception_created';
            $exception->fill($attributes)->save();
            $this->audit->record($actor, $branch, $event, array_keys($attributes));
        });

        return $exception->refresh();
    }

    public function delete(User $actor, BranchHourException $exception): void
    {
        DB::transaction(function () use ($actor, $exception): void {
            $exception->delete();
            $this->audit->record($actor, Branch::withTrashed()->findOrFail($exception->branch_id), 'branch.hour_exception_deleted');
        });
    }
}
