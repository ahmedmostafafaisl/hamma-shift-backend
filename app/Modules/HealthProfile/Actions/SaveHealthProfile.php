<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Actions;

use App\Modules\HealthProfile\Exceptions\ConsentRequiredException;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Health\HealthAccessLogger;
use Illuminate\Support\Facades\DB;

/**
 * PUT /me/health-profile: replaces the whole profile (omitted fields are cleared).
 * Health-key fields need the health_profile consent (ADR-007); birth year and sex do not (H7).
 */
final readonly class SaveHealthProfile
{
    public function __construct(private HealthAccessLogger $accessLog) {}

    /** @param  array<string, mixed>  $data  validated input */
    public function execute(User $user, array $data): HealthProfile
    {
        $values = [
            'birth_year' => $data['birth_year'] ?? null,
            'sex' => $data['sex'] ?? null,
            'weight_kg' => $data['weight_kg'] ?? null,
            'height_cm' => $data['height_cm'] ?? null,
            'conditions' => self::codedList($data['conditions'] ?? null),
            'allergies' => self::codedList($data['allergies'] ?? null),
            'medications' => self::medications($data['medications'] ?? null),
            'diet_goal' => $data['diet_goal'] ?? null,
            'activity_level' => $data['activity_level'] ?? null,
        ];

        $sendsHealthData = array_filter(array_intersect_key($values, array_flip(HealthProfile::HEALTH_FIELDS)), fn (mixed $v): bool => $v !== null) !== [];

        if ($sendsHealthData && ! $user->hasConsent(ConsentPurpose::HealthProfile)) {
            throw new ConsentRequiredException(ConsentPurpose::HealthProfile);
        }

        return DB::transaction(function () use ($user, $values): HealthProfile {
            $profile = HealthProfile::query()->lockForUpdate()->find($user->id) ?? new HealthProfile(['user_id' => $user->id]);
            $profile->forceFill($values + ['health_updated_at' => now()])->save();

            $this->accessLog->record(HealthAccessLogger::ACTOR_USER, $user->id, $user->id, 'health_profile', 'update', 'PUT /me/health-profile', $user->id);

            return $profile;
        });
    }

    /** @return array{codes: list<string>, other: string|null}|null */
    private static function codedList(mixed $input): ?array
    {
        if (! is_array($input)) {
            return null;
        }

        /** @var list<string> $codes */
        $codes = array_values(array_unique(is_array($input['codes'] ?? null) ? $input['codes'] : []));
        $other = is_string($input['other'] ?? null) && $input['other'] !== '' ? $input['other'] : null;

        return $codes === [] && $other === null ? null : ['codes' => $codes, 'other' => $other];
    }

    /** @return list<array{name: string, dose: string|null}>|null */
    private static function medications(mixed $input): ?array
    {
        if (! is_array($input) || $input === []) {
            return null;
        }

        return array_values(array_map(fn (array $m): array => [
            'name' => (string) $m['name'],
            'dose' => isset($m['dose']) && $m['dose'] !== '' ? (string) $m['dose'] : null,
        ], $input));
    }
}
