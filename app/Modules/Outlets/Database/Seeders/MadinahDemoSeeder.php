<?php

declare(strict_types=1);

namespace App\Modules\Outlets\Database\Seeders;

use App\Modules\Outlets\Enums\BranchStatus;
use App\Modules\Outlets\Enums\OutletBadge;
use App\Modules\Outlets\Enums\OutletCategory;
use App\Modules\Outlets\Enums\OutletStatus;
use App\Modules\Outlets\Models\Branch;
use App\Modules\Outlets\Models\BranchHour;
use App\Modules\Outlets\Models\Outlet;
use App\Modules\Outlets\Models\OutletBadgeGrant;
use App\Modules\Outlets\Services\OutletSearchIndexer;
use App\Shared\Contracts\CityLocator;
use App\Shared\Geo\GeoPoint;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Decision O14 / ADR-010: obviously fictional outlets around the Prophet's Mosque for local,
 * staging and Flutter testing. Refuses to run in production; never run by migrations.
 *
 *   php artisan db:seed --class="App\Modules\Outlets\Database\Seeders\MadinahDemoSeeder"
 */
final class MadinahDemoSeeder extends Seeder
{
    private const COUNT = 40;

    private const CENTER = [24.4672, 39.6112];

    public function run(CityLocator $cities, OutletSearchIndexer $indexer): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder never runs in production.');
        }

        $cityId = $cities->activeCityId('madinah') ?? throw new RuntimeException('Run the migrations first (Madinah is seeded by them).');
        $categories = OutletCategory::cases();

        for ($i = 1; $i <= self::COUNT; $i++) {
            $category = $categories[$i % count($categories)];
            $outlet = Outlet::query()->create([
                'category' => $category,
                'name' => ['ar' => "{$category->label('ar')} تجريبي {$i}", 'en' => "Demo {$category->label('en')} {$i}"],
                'description' => ['ar' => 'بيانات تجريبية للاختبار فقط.', 'en' => 'Demo data for testing only.'],
                'status' => OutletStatus::Published,
                'published_at' => now(),
            ]);

            foreach (range(1, 1 + $i % 3) as $n) {
                $point = new GeoPoint(
                    self::CENTER[0] + (random_int(-200, 200) / 10000),
                    self::CENTER[1] + (random_int(-200, 200) / 10000),
                );
                $branch = Branch::query()->create([
                    'outlet_id' => $outlet->id,
                    'city_id' => $cityId,
                    'name' => ['ar' => "فرع {$n}", 'en' => "Branch {$n}"],
                    'address' => ['ar' => 'عنوان تجريبي، المدينة المنورة', 'en' => 'Demo address, Madinah'],
                    'location' => $point->toPoint(),
                    'is_open_24h' => $i % 10 === 0,
                    'status' => BranchStatus::Active,
                ]);

                foreach (range(0, 6) as $day) {
                    BranchHour::query()->create(['branch_id' => $branch->id, 'day_of_week' => $day, 'opens_at' => '07:00', 'closes_at' => '01:00']);
                }
            }

            if ($i % 4 === 0) {
                OutletBadgeGrant::query()->create([
                    'outlet_id' => $outlet->id,
                    'badge' => OutletBadge::HealthyChoice,
                    'granted_at' => now(),
                    'note' => 'Demo data',
                ]);
            }

            $indexer->rebuild($outlet);
        }
    }
}
