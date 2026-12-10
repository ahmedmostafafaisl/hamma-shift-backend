<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\MenuSection;
use App\Modules\Nutrition\Models\NutritionImport;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Services\MenuImportReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Identity\DashboardClient;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

function importer(TestCase $test, string $role = 'nutrition_reviewer'): DashboardClient
{
    $user = User::factory()->withEmail()->create();
    $user->syncRoles(['user', $role]);

    return (new DashboardClient($test))->signIn($user);
}

/** @return array<string, string> a valid row keyed by template column */
function importRow(array $overrides = []): array
{
    return $overrides + [
        'external_ref' => 'GRL-001', 'section_ar' => 'سلطات', 'section_en' => 'Salads',
        'name_ar' => 'سلطة دجاج مشوي', 'name_en' => 'Grilled chicken salad', 'description_ar' => '', 'description_en' => '',
        'basis' => 'per_serving', 'serving_size' => '350', 'serving_unit' => 'g', 'serving_label_ar' => '', 'serving_label_en' => '',
        'energy_kcal' => '420', 'protein_g' => '35', 'carbohydrate_g' => '20', 'sugars_g' => '6', 'fat_g' => '22',
        'saturated_fat_g' => '5', 'fibre_g' => '5', 'sodium_mg' => '780',
        'allergens' => 'milk', 'may_contain' => 'sesame|mustard', 'source' => 'label', 'is_available' => '1',
    ];
}

/** @param  list<array<string, string>>  $rows */
function csvUpload(array $rows, string $name = 'menu.csv'): UploadedFile
{
    $handle = fopen('php://temp', 'w+b');
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, MenuImportReader::COLUMNS, ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($handle, array_map(fn (string $c) => $row[$c] ?? '', MenuImportReader::COLUMNS), ',', '"', '');
    }

    rewind($handle);

    return UploadedFile::fake()->createWithContent($name, (string) stream_get_contents($handle));
}

/** @param  list<array<string, string>>  $rows */
function xlsxUpload(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'menu').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(MenuImportReader::COLUMNS));

    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues(array_map(fn (string $c) => is_numeric($row[$c] ?? null) ? (float) $row[$c] : ($row[$c] ?? ''), MenuImportReader::COLUMNS)));
    }

    $writer->close();

    return new UploadedFile($path, 'menu.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

it('requires menus.import', function () {
    $outlet = makeOutlet();

    importer($this, 'content_editor')->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow()])])->assertForbidden();
    importer($this, 'content_editor')->get('/api/v1/admin/menu-imports/template')->assertForbidden();
    $this->postJson("/api/v1/admin/outlets/{$outlet->id}/menu-imports")->assertUnauthorized();
});

it('imports a CSV: creates sections and items, values wait for review', function () {
    $outlet = makeOutlet();

    $id = importer($this)->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([
        importRow(),
        importRow(['external_ref' => 'JUI-001', 'section_ar' => 'مشروبات', 'section_en' => 'Drinks', 'name_ar' => 'عصير برتقال', 'name_en' => 'Orange juice',
            'basis' => 'per_100ml', 'serving_size' => '', 'serving_unit' => '', 'energy_kcal' => '45', 'protein_g' => '0.7', 'carbohydrate_g' => '10.4',
            'sugars_g' => '8.4', 'fat_g' => '0.2', 'saturated_fat_g' => '0', 'fibre_g' => '0.2', 'sodium_mg' => '1', 'allergens' => '', 'may_contain' => '', 'is_available' => '0']),
    ])])->assertStatus(202)->json('data.id');

    importer($this)->get("/api/v1/admin/menu-imports/{$id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.rows', 2)
        ->assertJsonPath('data.created', 2)
        ->assertJsonPath('data.failed', 0);

    $juice = MenuItem::query()->where('external_ref', 'JUI-001')->sole();
    expect(MenuSection::query()->where('outlet_id', $outlet->id)->count())->toBe(2)
        ->and($juice->is_available)->toBeFalse()
        ->and($juice->current_nutrition_id)->toBeNull()
        ->and(NutritionSubmission::query()->where('status', SubmissionStatus::Pending->value)->where('submitted_via', 'import')->count())->toBe(2)
        ->and(NutritionSubmission::query()->where('subject_id', MenuItem::query()->where('external_ref', 'GRL-001')->value('id'))->value('may_contain'))->toBe(['sesame', 'mustard']);
});

it('reports invalid rows with row and column and imports the rest', function () {
    $outlet = makeOutlet();

    $id = importer($this)->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([
        importRow(),
        importRow(['external_ref' => 'BAD-1', 'name_en' => '']),
        importRow(['external_ref' => 'BAD-2', 'allergens' => 'milk|chocolate']),
        importRow(['external_ref' => 'BAD-3', 'energy_kcal' => '900']),
    ])])->assertStatus(202)->json('data.id');

    $import = NutritionImport::query()->findOrFail($id);
    expect($import->status)->toBe('completed')
        ->and($import->created)->toBe(1)
        ->and($import->failed)->toBe(3)
        ->and(collect($import->errors)->map(fn ($e) => [$e['row'], $e['column']])->all())
        ->toBe([[3, 'name_en'], [4, 'allergens'], [5, 'energy_kcal']]);
});

it('upserts by external_ref: changed values make a new pending submission, unchanged ones nothing', function () {
    $outlet = makeOutlet();
    $client = importer($this);
    $client->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow()])])->assertStatus(202);

    $again = $client->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow()])])->json('data.id');
    expect(NutritionImport::query()->findOrFail($again)->only(['created', 'updated']))->toBe(['created' => 0, 'updated' => 0])
        ->and(NutritionSubmission::query()->count())->toBe(1);

    $changed = $client->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow(['energy_kcal' => '430', 'name_en' => 'Chicken salad'])])])->json('data.id');
    expect(NutritionImport::query()->findOrFail($changed)->updated)->toBe(1)
        ->and(MenuItem::query()->count())->toBe(1)
        ->and(MenuItem::query()->sole()->getTranslation('name', 'en'))->toBe('Chicken salad')
        ->and(NutritionSubmission::query()->count())->toBe(2);
});

it('saves nothing on a dry run', function () {
    $outlet = makeOutlet();

    $id = importer($this)->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow(), importRow(['external_ref' => 'X', 'basis' => 'per_week'])]), 'dry_run' => true])
        ->assertStatus(202)->assertJsonPath('data.dry_run', true)->json('data.id');

    expect(NutritionImport::query()->findOrFail($id)->only(['created', 'failed']))->toBe(['created' => 1, 'failed' => 1])
        ->and(MenuItem::query()->count())->toBe(0)
        ->and(MenuSection::query()->count())->toBe(0)
        ->and(NutritionSubmission::query()->count())->toBe(0);
});

it('imports .xlsx files', function () {
    $outlet = makeOutlet();

    $id = importer($this)->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => xlsxUpload([importRow()])])
        ->assertStatus(202)->json('data.id');

    expect(NutritionImport::query()->findOrFail($id)->only(['status', 'created', 'failed']))->toBe(['status' => 'completed', 'created' => 1, 'failed' => 0])
        ->and(MenuItem::query()->sole()->getTranslation('name', 'ar'))->toBe('سلطة دجاج مشوي');
});

it('fails a file without the template columns, and rejects other file types', function () {
    $outlet = makeOutlet();
    $client = importer($this);

    $id = $client->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => UploadedFile::fake()->createWithContent('menu.csv', "name,kcal\nSalad,400\n")])
        ->assertStatus(202)->json('data.id');
    expect(NutritionImport::query()->findOrFail($id)->status)->toBe('failed');

    $client->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')])
        ->assertUnprocessable();
    $client->json('POST', '/api/v1/admin/outlets/01J00000000000000000000000/menu-imports', ['file' => csvUpload([importRow()])])->assertNotFound();
});

it('serves the CSV template with a BOM and every column', function () {
    $content = importer($this)->get('/api/v1/admin/menu-imports/template')->assertOk()->streamedContent();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(str_getcsv(strtok(substr($content, 3), "\n"), ',', '"', ''))->toBe(MenuImportReader::COLUMNS);
});

it('deletes uploaded files after 30 days and keeps the report', function () {
    $outlet = makeOutlet();
    $id = importer($this)->json('POST', "/api/v1/admin/outlets/{$outlet->id}/menu-imports", ['file' => csvUpload([importRow()])])->json('data.id');
    $import = NutritionImport::query()->findOrFail($id);
    $path = (string) $import->file_path;
    Storage::disk('local')->assertExists($path);

    $this->travel(31)->days();
    Artisan::call('model:prune', ['--model' => [NutritionImport::class]]);

    Storage::disk('local')->assertMissing($path);
    expect($import->refresh()->file_path)->toBeNull();
});
