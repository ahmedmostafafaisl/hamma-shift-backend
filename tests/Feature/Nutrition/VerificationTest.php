<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Events\MenuItemVerified;
use App\Modules\Nutrition\Models\NutritionSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('media');
    Storage::fake('media_originals');
});

/** @return array{0: User, 1: DashboardClient} */
function reviewer(TestCase $test, string $role = 'nutrition_reviewer'): array
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return [$user, (new DashboardClient($test))->signIn($user)];
}

it('requires nutrition.verify for the queue and reviews', function () {
    $submission = makeSubmission(makeMenuItem(makeOutlet()), [], SubmissionStatus::Pending);
    [, $editor] = reviewer($this, 'content_editor');

    $editor->get('/api/v1/admin/nutrition/queue')->assertForbidden();
    $editor->post("/api/v1/admin/nutrition/submissions/{$submission->id}/verify")->assertForbidden();
    $editor->post("/api/v1/admin/nutrition/submissions/{$submission->id}/reject", ['reason' => 'Wrong'])->assertForbidden();
    $this->postJson("/api/v1/admin/nutrition/submissions/{$submission->id}/verify")->assertUnauthorized();
});

it('lists pending submissions oldest first, hiding the reviewer\'s own, with filters', function () {
    [$me, $client] = reviewer($this);
    $outlet = makeOutlet();
    $item = makeMenuItem($outlet);
    $other = makeMenuItem(makeOutlet());
    $mine = makeSubmission($item, [], SubmissionStatus::Pending, $me->id);
    $first = makeSubmission($item, ['energy_kcal' => 410], SubmissionStatus::Pending);
    $second = makeSubmission($other, ['source' => 'lab'], SubmissionStatus::Pending);
    makeSubmission(makeProduct(), [], SubmissionStatus::Verified);

    $client->get('/api/v1/admin/nutrition/queue')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->id)
        ->assertJsonPath('data.0.subject.type', 'menu_item')
        ->assertJsonPath('data.0.subject.outlet_id', $outlet->id)
        ->assertJsonPath('data.1.id', $second->id)
        ->assertJsonStructure(['meta' => ['current_page', 'total']]);

    $client->get("/api/v1/admin/nutrition/queue?filter[outlet]={$outlet->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
    $client->get('/api/v1/admin/nutrition/queue?filter[source]=lab')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id);
    $client->get('/api/v1/admin/nutrition/queue?filter[source]=guess')->assertUnprocessable();

    expect($mine->exists)->toBeTrue();
});

it('verifies a submission: supersedes the old values and shows the new ones', function () {
    [$me, $client] = reviewer($this);
    $item = makeMenuItem(makeOutlet());
    $old = makeSubmission($item);
    $new = makeSubmission($item, ['energy_kcal' => 300, 'protein_g' => 30, 'carbohydrate_g' => 20, 'sugars_g' => 5, 'fat_g' => 10, 'saturated_fat_g' => 3], SubmissionStatus::Pending);

    $client->post("/api/v1/admin/nutrition/submissions/{$new->id}/verify")
        ->assertOk()
        ->assertJsonPath('data.status', 'verified')
        ->assertJsonPath('data.reviewed_by', $me->id);

    expect($old->refresh()->status)->toBe(SubmissionStatus::Superseded)
        ->and($item->refresh()->current_nutrition_id)->toBe($new->id);

    $this->getJson("/api/v1/app/menu-items/{$item->id}")->assertJsonPath('data.energy_kcal', 300);

    $client->post("/api/v1/admin/nutrition/submissions/{$new->id}/verify")->assertStatus(409)->assertJsonPath('error.code', 'SUBMISSION_NOT_PENDING');
    $client->post('/api/v1/admin/nutrition/submissions/01J00000000000000000000000/verify')->assertNotFound();

    expect(Activity::query()->where('log_name', 'nutrition')->where('event', 'nutrition.verified')->exists())->toBeTrue();
});

it('enforces four eyes: nobody reviews their own submission, not even an admin', function () {
    [$me, $client] = reviewer($this, 'super_admin');
    $item = makeMenuItem(makeOutlet());

    $id = $client->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues())->assertCreated()->json('data.id');

    $client->post("/api/v1/admin/nutrition/submissions/{$id}/verify")->assertForbidden()->assertJsonPath('error.code', 'SELF_REVIEW_FORBIDDEN');
    $client->post("/api/v1/admin/nutrition/submissions/{$id}/reject", ['reason' => 'Mine'])->assertForbidden();
    $client->get('/api/v1/admin/nutrition/queue')->assertJsonCount(0, 'data');

    [, $colleague] = reviewer($this);
    $colleague->post("/api/v1/admin/nutrition/submissions/{$id}/verify")->assertOk();
    expect($item->refresh()->current_nutrition_id)->toBe($id);
});

it('rejects with a required reason and keeps the current values', function () {
    [, $client] = reviewer($this);
    $item = makeMenuItem(makeOutlet());
    $current = makeSubmission($item);
    $pending = makeSubmission($item, ['energy_kcal' => 500], SubmissionStatus::Pending);

    $client->post("/api/v1/admin/nutrition/submissions/{$pending->id}/reject")->assertUnprocessable();
    $client->post("/api/v1/admin/nutrition/submissions/{$pending->id}/reject", ['reason' => 'Label photo is unreadable'])
        ->assertOk()->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.rejection_reason', 'Label photo is unreadable');

    expect($item->refresh()->current_nutrition_id)->toBe($current->id)
        ->and($current->refresh()->status)->toBe(SubmissionStatus::Verified);
});

it('shows the history of a subject, newest first', function () {
    [, $client] = reviewer($this);
    $item = makeMenuItem(makeOutlet());
    makeSubmission($item);
    $latest = makeSubmission($item, ['energy_kcal' => 410], SubmissionStatus::Pending);

    $client->get("/api/v1/admin/nutrition/subjects/menu_item/{$item->id}/history")
        ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $latest->id);
    $client->get("/api/v1/admin/nutrition/subjects/outlet/{$item->id}/history")->assertNotFound();
});

it('streams evidence to reviewers only', function () {
    [, $author] = reviewer($this);
    $item = makeMenuItem(makeOutlet());
    $id = $author->json('POST', "/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues() + ['evidence' => UploadedFile::fake()->image('label.jpg')])
        ->assertCreated()->json('data.id');

    [, $colleague] = reviewer($this);
    $colleague->get("/api/v1/admin/nutrition/submissions/{$id}/evidence")->assertOk();

    [, $editor] = reviewer($this, 'content_editor');
    $editor->get("/api/v1/admin/nutrition/submissions/{$id}/evidence")->assertForbidden();

    $without = makeSubmission($item, ['energy_kcal' => 410], SubmissionStatus::Pending);
    $colleague->get("/api/v1/admin/nutrition/submissions/{$without->id}/evidence")->assertNotFound();
    expect(NutritionSubmission::query()->count())->toBe(2);
});

it('raises MenuItemVerified with IDs only when values are verified', function () {
    Event::fake([MenuItemVerified::class]);
    [, $client] = reviewer($this);
    $item = makeMenuItem(makeOutlet());
    $submission = makeSubmission($item, [], SubmissionStatus::Pending);

    $client->post("/api/v1/admin/nutrition/submissions/{$submission->id}/reject", ['reason' => 'Unreadable']);
    Event::assertNotDispatched(MenuItemVerified::class);

    $next = makeSubmission($item, ['energy_kcal' => 410], SubmissionStatus::Pending);
    $client->post("/api/v1/admin/nutrition/submissions/{$next->id}/verify")->assertOk();

    Event::assertDispatched(MenuItemVerified::class, fn (MenuItemVerified $e) => $e->submissionId === $next->id
        && $e->subjectType === 'menu_item' && $e->subjectId === $item->id);
});
