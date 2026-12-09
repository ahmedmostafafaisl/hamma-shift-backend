<?php

declare(strict_types=1);

namespace App\Modules\Geography\Actions;

use App\Modules\Geography\Models\PointOfInterest;
use App\Modules\Geography\Models\Zone;
use App\Modules\Geography\Services\GeographyAudit;
use App\Modules\Geography\Services\GeographyCache;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** DELETE and POST …/restore for zones and points of interest (soft deletes, ADR-002). */
final readonly class ArchiveGeographyRecord
{
    public function __construct(
        private GeographyAudit $audit,
        private GeographyCache $cache,
    ) {}

    public function delete(User $actor, Zone|PointOfInterest $record): void
    {
        DB::transaction(function () use ($actor, $record): void {
            $record->delete();
            $this->audit->record($actor, $record, self::name($record).'.deleted');
        });

        $this->cache->flush();
    }

    public function restore(User $actor, Zone|PointOfInterest $record): void
    {
        DB::transaction(function () use ($actor, $record): void {
            $record->restore();
            $this->audit->record($actor, $record, self::name($record).'.restored');
        });

        $this->cache->flush();
    }

    private static function name(Zone|PointOfInterest $record): string
    {
        return $record instanceof Zone ? 'zone' : 'point_of_interest';
    }
}
