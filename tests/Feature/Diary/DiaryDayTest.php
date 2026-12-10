<?php

declare(strict_types=1);

use App\Modules\Diary\Models\DiaryEntry;
use App\Modules\Diary\Models\DiarySetting;
use App\Modules\Diary\Models\WaterEntry;
use App\Modules\Diary\Services\DiaryEraser;
use App\Modules\HealthProfile\Models\HealthProfile;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Models\User;
use App\Shared\Contracts\UserDataEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC')));

function logManual(TestCase $test, string $token, string $name, int $kcal, string $meal, string $at, array $extra = []): string
{
    return (string) $test->postJson('/api/v1/app/me/diary/entries', ['kind' => 'manual', 'name' => $name, 'energy_kcal' => $kcal, 'meal' => $meal, 'consumed_at' => $at] + $extra, diaryHeaders($token, null, ['Accept-Language' => 'en']))
        ->assertCreated()->json('data.id');
}

function adultProfile(User $user, array $overrides = []): void
{
    HealthProfile::query()->create($overrides + [
        'user_id' => $user->id, 'birth_year' => 1980, 'sex' => 'male',
        'weight_kg' => 80.0, 'height_cm' => 180, 'activity_level' => 'moderate', 'diet_goal' => 'maintain',
    ]);
}

it('shows a day by meal with totals, the reference budget and water', function () {
    [, $token] = diaryUser();
    logManual($this, $token, 'Foul', 400, 'breakfast', '2026-12-10T05:00:00Z', ['protein_g' => 20]);
    logManual($this, $token, 'Kabsa', 800, 'lunch', '2026-12-10T10:00:00Z', ['protein_g' => 40.25, 'sodium_mg' => 1200]);
    logManual($this, $token, 'Yesterday', 999, 'dinner', '2026-12-09T18:00:00Z');
    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 500], diaryHeaders($token))->assertCreated();
    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 250], diaryHeaders($token))->assertCreated();

    $this->getJson('/api/v1/app/me/diary/days/2026-12-10', asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.budget', ['energy_kcal' => 2000, 'basis' => 'reference'])
        ->assertJsonPath('data.totals.energy_kcal', 1200)
        ->assertJsonPath('data.totals.protein_g', 60.3)
        ->assertJsonPath('data.totals.sodium_mg', 1200)
        ->assertJsonPath('data.totals.fat_g', null)
        ->assertJsonPath('data.remaining_kcal', 800)
        ->assertJsonCount(2, 'data.meals')
        ->assertJsonPath('data.meals.0.meal', 'breakfast')
        ->assertJsonPath('data.meals.0.label', 'Breakfast')
        ->assertJsonPath('data.meals.1.entries.0.name', 'Kabsa')
        ->assertJsonPath('data.water.total_ml', 750)
        ->assertJsonPath('data.water.target_ml', 2000);

    $this->getJson('/api/v1/app/me/diary/days/2026-12-08', asBearer($token))
        ->assertOk()->assertJsonPath('data.totals.energy_kcal', 0)->assertJsonCount(0, 'data.meals');
    $this->getJson('/api/v1/app/me/diary/days/2026-13-01', asBearer($token))->assertNotFound();
});

it('lists day totals for a range, empty days included', function () {
    [, $token] = diaryUser();
    logManual($this, $token, 'A', 300, 'lunch', '2026-12-08T10:00:00Z');
    logManual($this, $token, 'B', 200, 'dinner', '2026-12-08T17:00:00Z');
    logManual($this, $token, 'C', 500, 'lunch', '2026-12-10T10:00:00Z');
    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 300, 'consumed_at' => '2026-12-09T09:00:00Z'], diaryHeaders($token))->assertCreated();

    $this->getJson('/api/v1/app/me/diary/days?from=2026-12-08&to=2026-12-10', asBearer($token))
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.totals.energy_kcal', 500)
        ->assertJsonPath('data.0.entries', 2)
        ->assertJsonPath('data.1.totals.energy_kcal', 0)
        ->assertJsonPath('data.1.water_ml', 300)
        ->assertJsonPath('data.2.totals.energy_kcal', 500)
        ->assertJsonPath('meta.budget.basis', 'reference');

    $this->getJson('/api/v1/app/me/diary/days?from=2026-11-01&to=2026-12-10', asBearer($token))->assertUnprocessable();
    $this->getJson('/api/v1/app/me/diary/days?from=2026-12-10&to=2026-12-01', asBearer($token))->assertUnprocessable();
});

it('computes the budget: user target, then the consented profile, then the reference', function () {
    [$user, $token] = diaryUser();
    adultProfile($user);

    // no consent: weight and height are not used
    $this->getJson('/api/v1/app/me/diary/settings', asBearer($token))->assertOk()->assertJsonPath('data.budget.basis', 'reference');

    grantConsent($user, ConsentPurpose::HealthProfile);
    // 10*80 + 6.25*180 - 5*46 + 5 = 1700; x1.55 = 2635 -> 2640
    $this->getJson('/api/v1/app/me/diary/settings', asBearer($token))
        ->assertJsonPath('data.budget', ['energy_kcal' => 2640, 'basis' => 'profile']);

    $this->putJson('/api/v1/app/me/diary/settings', ['calorie_target' => 1800, 'water_target_ml' => 2500], asBearer($token))
        ->assertOk()
        ->assertJsonPath('data.budget', ['energy_kcal' => 1800, 'basis' => 'user'])
        ->assertJsonPath('data.water_target_effective_ml', 2500);
    $this->getJson('/api/v1/app/me/diary/days/2026-12-10', asBearer($token))->assertJsonPath('data.water.target_ml', 2500);

    $this->putJson('/api/v1/app/me/diary/settings', ['calorie_target' => null, 'water_target_ml' => null], asBearer($token))
        ->assertOk()->assertJsonPath('data.budget.basis', 'profile');
    $this->putJson('/api/v1/app/me/diary/settings', ['calorie_target' => 500, 'water_target_ml' => null], asBearer($token))->assertUnprocessable();
    $this->putJson('/api/v1/app/me/diary/settings', ['water_target_ml' => null], asBearer($token))->assertUnprocessable();
});

it('applies the goal and the floor, and skips the profile for minors', function () {
    [$woman, $token] = diaryUser();
    adultProfile($woman, ['sex' => 'female', 'birth_year' => 1990, 'weight_kg' => 50.0, 'height_cm' => 150, 'activity_level' => 'sedentary', 'diet_goal' => 'lose_weight']);
    grantConsent($woman, ConsentPurpose::HealthProfile);
    // 500 + 937.5 - 180 - 161 = 1096.5; x1.2 = 1315.8; -500 = 815.8 -> floor 1200
    $this->getJson('/api/v1/app/me/diary/settings', asBearer($token))->assertJsonPath('data.budget', ['energy_kcal' => 1200, 'basis' => 'profile']);

    [$teen, $teenToken] = diaryUser();
    adultProfile($teen, ['birth_year' => 2012]);
    grantConsent($teen, ConsentPurpose::HealthProfile);
    $this->getJson('/api/v1/app/me/diary/settings', asBearer($teenToken))->assertJsonPath('data.budget.basis', 'reference');
});

it('shows recent items, most logged first', function () {
    [, $token] = diaryUser();
    $item = makeMenuItem(makeOutlet());
    makeSubmission($item);

    foreach (range(1, 3) as $i) {
        $this->postJson('/api/v1/app/me/diary/entries', ['kind' => 'menu_item', 'menu_item_id' => $item->id, 'servings' => 1, 'meal' => 'lunch', 'consumed_at' => "2026-12-0{$i}T10:00:00Z"], diaryHeaders($token))->assertCreated();
    }
    logManual($this, $token, 'Dates', 70, 'iftar', '2026-12-09T15:00:00Z');

    $this->getJson('/api/v1/app/me/diary/recent', asBearer($token, ['Accept-Language' => 'en']))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.times_logged', 3)
        ->assertJsonPath('data.0.last_entry.menu_item_id', $item->id)
        ->assertJsonPath('data.0.last_entry.consumed_at', '2026-12-03T10:00:00Z')
        ->assertJsonPath('data.1.last_entry.name', 'Dates');
});

it('logs and deletes water, owner only', function () {
    [, $token] = diaryUser();
    $id = $this->postJson('/api/v1/app/me/water', ['amount_ml' => 330], diaryHeaders($token))
        ->assertCreated()->assertJsonPath('data.amount_ml', 330)->assertJsonPath('data.date', '2026-12-10')->json('data.id');

    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 10], diaryHeaders($token))->assertUnprocessable();
    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 250, 'consumed_at' => '2026-12-11T10:00:00Z'], diaryHeaders($token))->assertUnprocessable();

    [, $other] = diaryUser();
    $this->deleteJson("/api/v1/app/me/water/{$id}", [], asBearer($other))->assertNotFound();
    $this->deleteJson("/api/v1/app/me/water/{$id}", [], asBearer($token))->assertNoContent();
    expect(WaterEntry::query()->count())->toBe(0);
});

it('erases every diary row of a user and nothing else', function () {
    [$user, $token] = diaryUser();
    [, $otherToken] = diaryUser();
    logManual($this, $token, 'Mine', 100, 'lunch', '2026-12-10T10:00:00Z');
    logManual($this, $otherToken, 'Theirs', 100, 'lunch', '2026-12-10T10:00:00Z');
    $this->postJson('/api/v1/app/me/water', ['amount_ml' => 300], diaryHeaders($token))->assertCreated();
    $this->putJson('/api/v1/app/me/diary/settings', ['calorie_target' => 1800, 'water_target_ml' => null], asBearer($token))->assertOk();

    expect(collect(app()->tagged(UserDataEraser::TAG))->map(fn ($e) => $e::class)->all())->toContain(DiaryEraser::class);

    app(DiaryEraser::class)->erase($user->id);
    app(DiaryEraser::class)->erase($user->id);

    expect(DiaryEntry::query()->count())->toBe(1)
        ->and(WaterEntry::query()->count())->toBe(0)
        ->and(DiarySetting::query()->count())->toBe(0);
});
