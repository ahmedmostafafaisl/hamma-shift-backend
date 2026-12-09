<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OutletAudit;
use App\Modules\Outlets\Services\OutletSearchIndexer;
use Illuminate\Support\Facades\DB;

/** POST /admin/outlets/{id}/branches and PATCH /admin/branches/{id}. */
final readonly class SaveBranch
{
    public function __construct(
        private OutletSearchIndexer $indexer,
        private OutletAudit $audit,
    ) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, Outlet $outlet, ?Branch $branch, array $attributes): Branch
    {
        $branch ??= new Branch(['outlet_id' => $outlet->id]);

        DB::transaction(function () use ($actor, $outlet, $branch, $attributes): void {
            $event = $branch->exists ? 'branch.updated' : 'branch.created';
            $branch->fill($attributes)->save();
            $this->indexer->rebuild($outlet);
            $this->audit->record($actor, $branch, $event, array_keys($attributes));
        });

        return $branch->refresh();
    }
}
