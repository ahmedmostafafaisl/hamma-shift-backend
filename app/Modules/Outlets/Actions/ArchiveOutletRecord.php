<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Services\OutletAudit;
use App\Modules\Outlets\Services\OutletSearchIndexer;
use Illuminate\Support\Facades\DB;

/** Soft delete and restore of outlets and branches (ADR-002). */
final readonly class ArchiveOutletRecord
{
    public function __construct(
        private OutletSearchIndexer $indexer,
        private OutletAudit $audit,
    ) {}

    public function delete(User $actor, Outlet|Branch $record): void
    {
        DB::transaction(function () use ($actor, $record): void {
            $record->delete();
            $this->afterChange($record);
            $this->audit->record($actor, $record, self::name($record).'.deleted');
        });
    }

    public function restore(User $actor, Outlet|Branch $record): void
    {
        DB::transaction(function () use ($actor, $record): void {
            $record->restore();
            $this->afterChange($record);
            $this->audit->record($actor, $record, self::name($record).'.restored');
        });
    }

    private function afterChange(Outlet|Branch $record): void
    {
        if ($record instanceof Branch) {
            $outlet = Outlet::withTrashed()->find($record->outlet_id);
            if ($outlet !== null) {
                $this->indexer->rebuild($outlet);
            }
        }
    }

    private static function name(Outlet|Branch $record): string
    {
        return $record instanceof Outlet ? 'outlet' : 'branch';
    }
}
