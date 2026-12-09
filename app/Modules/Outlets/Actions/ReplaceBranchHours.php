<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Services\OutletAudit;
use Illuminate\Support\Facades\DB;

/** PUT /admin/branches/{id}/hours: replaces the whole week. */
final readonly class ReplaceBranchHours
{
    public function __construct(private OutletAudit $audit) {}

    /** @param  list<array{day_of_week: int, opens_at: string, closes_at: string}>  $hours */
    public function execute(User $actor, Branch $branch, bool $openAllDay, array $hours): Branch
    {
        DB::transaction(function () use ($actor, $branch, $openAllDay, $hours): void {
            BranchHour::query()->where('branch_id', $branch->id)->delete();

            foreach ($hours as $hour) {
                BranchHour::query()->create(['branch_id' => $branch->id] + $hour);
            }

            $branch->forceFill(['is_open_24h' => $openAllDay])->save();
            $this->audit->record($actor, $branch, 'branch.hours_replaced');
        });

        return $branch->refresh();
    }
}
