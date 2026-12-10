<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Database\Factories\UserFactory;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Enums\UserStatus;
use App\Shared\Contracts\HasPreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * ADR-003: one account holds an optional phone and an optional email (at least one).
 *
 * @property string $id
 * @property string|null $name
 * @property string|null $phone
 * @property CarbonImmutable|null $phone_verified_at
 * @property string|null $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password
 * @property string $preferred_locale
 * @property UserStatus $status
 * @property string $security_stamp
 * @property string|null $previous_phone_hash
 * @property CarbonImmutable|null $last_active_at
 * @property CarbonImmutable $created_at
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property CarbonImmutable|null $deletion_requested_at
 * @property CarbonImmutable|null $deletion_due_at
 * @property string|null $deletion_cancel_token
 * @property CarbonImmutable|null $deletion_cancel_expires_at
 */
final class User extends Authenticatable implements HasPreferredLocale
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUlids, Notifiable, Prunable;

    protected $guarded = ['id'];

    /** No "remember me" cookie (ADR-003: no remembered devices), so no remember_token column. */
    protected $rememberTokenName = '';

    protected $hidden = ['password', 'security_stamp', 'previous_phone_hash', 'two_factor_secret', 'two_factor_recovery_codes', 'deletion_cancel_token'];

    protected static function booted(): void
    {
        self::creating(function (self $user): void {
            $user->security_stamp ??= (string) Str::ulid();
        });
    }

    public function preferredLocale(): string
    {
        return $this->preferred_locale;
    }

    /** Staff roles (ADR-004). Every app user has the "user" role only. */
    public const STAFF_ROLES = ['content_editor', 'nutrition_reviewer', 'health_operator', 'admin', 'super_admin'];

    public function isStaff(): bool
    {
        return $this->hasAnyRole(self::STAFF_ROLES);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** The current (not withdrawn, not replaced) grant for a purpose, if any. */
    public function activeConsent(ConsentPurpose $purpose, bool $lock = false): ?Consent
    {
        $query = $this->consents()
            ->where('purpose', $purpose->value)
            ->whereNull('withdrawn_at')
            ->whereNull('replaced_at')
            ->latest('id');

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    public function hasConsent(ConsentPurpose $purpose): bool
    {
        return $this->activeConsent($purpose) !== null;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email !== null && $this->email_verified_at !== null;
    }

    /** Ends every web session of this user (checked by EnsureSessionStampIsCurrent). */
    public function rotateSecurityStamp(): void
    {
        $this->forceFill(['security_stamp' => (string) Str::ulid()])->save();
    }

    /** @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /**
     * ADR-003: email sign-ups never verified are removed after config('identity.unverified_account_days')
     * (pending legal review, ADR-007).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()
            ->where('status', UserStatus::PendingVerification)
            ->where('created_at', '<', now()->subDays((int) config('identity.unverified_account_days', 7)));
    }

    protected function pruning(): void
    {
        $this->roles()->detach();
        $this->tokens()->delete();
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'last_active_at' => 'datetime',
            'status' => UserStatus::class,
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deletion_due_at' => 'datetime',
            'deletion_cancel_expires_at' => 'datetime',
        ];
    }
}
