<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OutletAudit;
use App\Modules\Outlets\Services\OutletSearchIndexer;
use Illuminate\Support\Facades\DB;

/** POST /admin/outlets (created as draft) and PATCH /admin/outlets/{id}. */
final readonly class SaveOutlet
{
    public function __construct(
        private OutletSearchIndexer $indexer,
        private OutletAudit $audit,
    ) {}

    /** @param  array<string, mixed>  $attributes */
    public function execute(User $actor, ?Outlet $outlet, array $attributes): Outlet
    {
        $outlet ??= new Outlet;

        DB::transaction(function () use ($actor, $outlet, $attributes): void {
            $event = $outlet->exists ? 'outlet.updated' : 'outlet.created';
            $outlet->fill($attributes)->save();
            $this->indexer->rebuild($outlet);
            $this->audit->record($actor, $outlet, $event, array_keys($attributes));
        });

        return $outlet->refresh();
    }
}
