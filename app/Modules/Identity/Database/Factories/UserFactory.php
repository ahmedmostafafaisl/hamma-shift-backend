<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Factories;

use App\Modules\Identity\Enums\UserStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Default: an active phone-only user (the most common pilgrim account).
 *
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+9665'.fake()->unique()->numerify('########'),
            'phone_verified_at' => now(),
            'email' => null,
            'email_verified_at' => null,
            'password' => null,
            'preferred_locale' => 'ar',
            'status' => UserStatus::Active,
            'last_active_at' => now(),
        ];
    }

    /** Verified email and a password ("Password123"). */
    public function withEmail(?string $email = null): static
    {
        return $this->state(fn () => [
            'email' => $email ?? fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'Password123',
        ]);
    }

    /** Email-only account, never verified (pending email sign-up). */
    public function pendingEmail(?string $email = null): static
    {
        return $this->state(fn () => [
            'phone' => null,
            'phone_verified_at' => null,
            'email' => $email ?? fake()->unique()->safeEmail(),
            'email_verified_at' => null,
            'password' => 'Password123',
            'status' => UserStatus::PendingVerification,
        ]);
    }

    public function disabled(): static
    {
        return $this->state(fn () => ['status' => UserStatus::Disabled]);
    }
}
