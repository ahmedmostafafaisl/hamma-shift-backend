<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('media');
    Storage::fake('media_originals');
});

function nutritionStaff(TestCase $test, string $role = 'nutrition_reviewer'): DashboardClient
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return (new DashboardClient($test))->signIn($user);
}

it('requires menus.manage for menus and products', function () {
    $outlet = makeOutlet();
    $item = makeMenuItem($outlet);
    $editor = nutritionStaff($this, 'content_editor');

    $editor->get("/api/v1/admin/outlets/{$outlet->id}/menu-items")->assertForbidden();
    $editor->post("/api/v1/admin/outlets/{$outlet->id}/menu-items", ['name' => ['ar' => 'أ', 'en' => 'A']])->assertForbidden();
    $editor->post("/api/v1/admin/outlets/{$outlet->id}/menu-sections", ['name' => ['ar' => 'أ', 'en' => 'A']])->assertForbidden();
    $editor->delete("/api/v1/admin/menu-items/{$item->id}")->assertForbidden();
    $editor->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues())->assertForbidden();
    $editor->get('/api/v1/admin/products')->assertForbidden();
    $this->getJson("/api/v1/admin/outlets/{$outlet->id}/menu-items")->assertUnauthorized();
});

it('manages sections: create, rename, order and delete', function () {
    $outlet = makeOutlet();
    $staff = nutritionStaff($this);

    $first = $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-sections", ['name' => ['ar' => 'سلطات', 'en' => 'Salads']])
        ->assertCreated()->assertJsonPath('data.position', 1)->json('data.id');
    $second = $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-sections", ['name' => ['ar' => 'مشروبات', 'en' => 'Drinks']])
        ->assertCreated()->assertJsonPath('data.position', 2)->json('data.id');
    $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-sections", ['name' => ['en' => 'Only English']])->assertUnprocessable();

    $staff->patch("/api/v1/admin/menu-sections/{$first}", ['name' => ['ar' => 'سلطات طازجة', 'en' => 'Fresh salads']])
        ->assertOk()->assertJsonPath('data.name.en', 'Fresh salads');

    $staff->put("/api/v1/admin/outlets/{$outlet->id}/menu-sections/order", ['ids' => [$second, $first]])
        ->assertOk()->assertJsonPath('data.0.id', $second);
    $staff->put("/api/v1/admin/outlets/{$outlet->id}/menu-sections/order", ['ids' => [$second]])->assertUnprocessable();

    $item = makeMenuItem($outlet, ['section_id' => $first]);
    $staff->delete("/api/v1/admin/menu-sections/{$first}")->assertNoContent();

    expect(MenuSection::query()->count())->toBe(1)
        ->and($item->refresh()->section_id)->toBeNull();
    $staff->delete('/api/v1/admin/menu-sections/01J00000000000000000000000')->assertNotFound();
});

it('creates, updates, archives and restores menu items', function () {
    $outlet = makeOutlet();
    $other = makeOutlet();
    $section = makeSection($outlet);
    $foreignSection = makeSection($other);
    $staff = nutritionStaff($this);

    $id = $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-items", [
        'name' => ['ar' => 'شوربة عدس', 'en' => 'Lentil soup'],
        'section_id' => $section->id,
        'external_ref' => 'SOUP-1',
    ])->assertCreated()
        ->assertJsonPath('data.name.ar', 'شوربة عدس')
        ->assertJsonPath('data.current_nutrition', null)
        ->assertJsonPath('data.pending_nutrition', null)
        ->json('data.id');

    expect(MenuItem::query()->find($id)?->getAttributes()['search_ar'])->toContain('عدس');

    $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-items", ['name' => ['ar' => 'أ', 'en' => 'A'], 'section_id' => $foreignSection->id])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['section_id']]]);
    $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-items", ['name' => ['ar' => 'أ', 'en' => 'A'], 'external_ref' => 'SOUP-1'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['external_ref']]]);
    $staff->post("/api/v1/admin/outlets/{$outlet->id}/menu-items", ['name' => ['ar' => 'أ']])->assertUnprocessable();

    $staff->patch("/api/v1/admin/menu-items/{$id}", ['is_available' => false])->assertOk()->assertJsonPath('data.is_available', false);

    $staff->delete("/api/v1/admin/menu-items/{$id}")->assertNoContent();
    $staff->get("/api/v1/admin/outlets/{$outlet->id}/menu-items")->assertOk()->assertJsonCount(0, 'data');
    $staff->get("/api/v1/admin/outlets/{$outlet->id}/menu-items?filter[trashed]=with")->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data', 'meta' => ['current_page', 'total'], 'links']);

    $staff->post("/api/v1/admin/menu-items/{$id}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    $staff->get("/api/v1/admin/menu-items/{$id}")->assertOk();
    $staff->get('/api/v1/admin/menu-items/01J00000000000000000000000')->assertNotFound();

    expect(Activity::query()->where('log_name', 'nutrition')->pluck('event')->all())
        ->toContain('menu_item.created', 'menu_item.updated', 'menu_item.archived', 'menu_item.restored');
});

it('stores a dish photo privately and serves conversions', function () {
    $item = makeMenuItem(makeOutlet());
    $staff = nutritionStaff($this);

    $staff->json('POST', "/api/v1/admin/menu-items/{$item->id}/photo", ['file' => UploadedFile::fake()->image('dish.jpg', 1200, 900)])
        ->assertCreated()->assertJsonStructure(['data' => ['photo' => ['thumb', 'card', 'large']]]);

    expect(Storage::disk('media_originals')->allFiles())->toHaveCount(1);

    $staff->json('POST', "/api/v1/admin/menu-items/{$item->id}/photo", ['file' => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')])
        ->assertUnprocessable();
    $staff->delete("/api/v1/admin/menu-items/{$item->id}/photo")->assertNoContent();
    expect($item->refresh()->getFirstMedia('photo'))->toBeNull();
});

it('manages products with a validated, unique barcode', function () {
    $staff = nutritionStaff($this);

    $id = $staff->post('/api/v1/admin/products', ['gtin' => '6281000000014', 'name' => ['ar' => 'لبن', 'en' => 'Laban']])
        ->assertCreated()->assertJsonPath('data.gtin', '06281000000014')->json('data.id');

    $staff->post('/api/v1/admin/products', ['gtin' => '06281000000014', 'name' => ['ar' => 'لبن', 'en' => 'Laban']])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['gtin']]]);
    $staff->post('/api/v1/admin/products', ['gtin' => '6281000000015', 'name' => ['ar' => 'لبن', 'en' => 'Laban']])
        ->assertUnprocessable();

    $staff->patch("/api/v1/admin/products/{$id}", ['gtin' => '6281000000014', 'brand' => ['ar' => 'مزرعة', 'en' => 'Farm']])
        ->assertOk()->assertJsonPath('data.brand.en', 'Farm');
    $staff->get('/api/v1/admin/products?q=628100')->assertOk()->assertJsonCount(1, 'data');
    $staff->get('/api/v1/admin/products?q=Laban')->assertOk()->assertJsonCount(1, 'data');

    $staff->delete("/api/v1/admin/products/{$id}")->assertNoContent();
    expect(Product::withTrashed()->find($id)?->trashed())->toBeTrue();
});

it('records a submission as pending, with evidence, and skips unchanged values', function () {
    $item = makeMenuItem(makeOutlet());
    $staff = nutritionStaff($this);

    $id = $staff->json('POST', "/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues() + [
        'evidence' => UploadedFile::fake()->image('label.jpg'),
        'evidence_note' => 'Photo of the menu board',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.energy_kcal', 420)
        ->assertJsonPath('data.has_evidence', true)
        ->assertJsonPath('data.submitted_via', 'dashboard')
        ->json('data.id');

    // the same values again: nothing new
    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['allergens' => ['milk']]))
        ->assertOk()->assertJsonPath('data', null)->assertJsonPath('meta.unchanged', true);

    expect(NutritionSubmission::query()->count())->toBe(1)
        ->and(NutritionSubmission::query()->find($id)?->getFirstMedia('evidence')?->disk)->toBe('media_originals');

    $staff->get("/api/v1/admin/menu-items/{$item->id}")->assertOk()->assertJsonPath('data.pending_nutrition.id', $id);
    $this->getJson("/api/v1/app/menu-items/{$item->id}")->assertJsonPath('data.nutrition_status', 'pending');
});

it('applies the sanity checks unless an override reason is given', function () {
    $item = makeMenuItem(makeOutlet());
    $staff = nutritionStaff($this);

    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['energy_kcal' => 900]))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['energy_kcal']]]);
    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['sugars_g' => 30]))
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['sugars_g']]]);
    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['allergens' => ['chocolate']]))
        ->assertUnprocessable();
    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['source' => 'guess']))
        ->assertUnprocessable();
    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['energy_kcal' => 6000]))
        ->assertUnprocessable();

    $staff->post("/api/v1/admin/menu-items/{$item->id}/nutrition", nutritionValues(['energy_kcal' => 900, 'override_reason' => 'Lab report includes sauce']))
        ->assertCreated()->assertJsonPath('data.override_reason', 'Lab report includes sauce');
});

it('submits values for products', function () {
    $product = makeProduct();

    nutritionStaff($this)->post("/api/v1/admin/products/{$product->id}/nutrition", nutritionValues(['basis' => 'per_100g', 'serving_size' => null, 'serving_unit' => null]))
        ->assertCreated()->assertJsonPath('data.subject_type', 'product');
    nutritionStaff($this)->post('/api/v1/admin/products/01J00000000000000000000000/nutrition', nutritionValues())->assertNotFound();
});
