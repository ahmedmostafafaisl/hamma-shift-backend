<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Database\Factories;

use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EmergencyContact> */
final class EmergencyContactFactory extends Factory
{
    protected $model = EmergencyContact::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->name(),
            'phone' => '+9665'.fake()->numerify('########'),
            'relationship' => Relationship::Relative,
            'position' => 1,
        ];
    }
}
