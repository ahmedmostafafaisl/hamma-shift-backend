<?php

declare(strict_types=1);

namespace App\Modules\Sos\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff-only note on an SOS.
 *
 * @property string $id
 * @property string $sos_id
 * @property string $author_id
 * @property string $body
 * @property CarbonImmutable $created_at
 */
final class SosNote extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }
}
