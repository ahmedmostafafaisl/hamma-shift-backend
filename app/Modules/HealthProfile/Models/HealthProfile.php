<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Models;

use App\Modules\HealthProfile\Enums\Sex;
use App\Modules\Identity\Models\User;
use App\Shared\Health\HealthEncrypted;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's health profile (ADR-007, docs/api/health-profile.md). Health columns are encrypted with
 * the health key and only filled while the health_profile consent is active.
 *
 * @property string $user_id
 * @property int|null $birth_year
 * @property Sex|null $sex
 * @property float|null $weight_kg
 * @property int|null $height_cm
 * @property array{codes: list<string>, other: string|null}|null $conditions
 * @property array{codes: list<string>, other: string|null}|null $allergies
 * @property list<array{name: string, dose: string|null}>|null $medications
 * @property string|null $diet_goal
 * @property string|null $activity_level
 * @property CarbonImmutable|null $health_updated_at
 * @property CarbonImmutable|null $updated_at
 */
final class HealthProfile extends Model
{
    /** Columns encrypted with the health key and gated by the health_profile consent. */
    public const HEALTH_FIELDS = ['weight_kg', 'height_cm', 'conditions', 'allergies', 'medications', 'diet_goal', 'activity_level'];

    protected $table = 'health_profiles';

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'birth_year' => 'integer',
            'sex' => Sex::class,
            'weight_kg' => HealthEncrypted::class.':float',
            'height_cm' => HealthEncrypted::class.':int',
            'conditions' => HealthEncrypted::class.':json',
            'allergies' => HealthEncrypted::class.':json',
            'medications' => HealthEncrypted::class.':json',
            'diet_goal' => HealthEncrypted::class,
            'activity_level' => HealthEncrypted::class,
            'health_updated_at' => 'datetime',
        ];
    }
}
