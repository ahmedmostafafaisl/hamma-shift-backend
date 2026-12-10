<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\Services\SubmissionRecorder;
use App\Modules\Nutrition\Services\SubmissionValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** POST /admin/menu-items/{id}/nutrition and /admin/products/{id}/nutrition (decision N2). */
final readonly class SubmitNutrition
{
    public function __construct(
        private SubmissionValidator $validator,
        private SubmissionRecorder $recorder,
    ) {}

    /**
     * @param  array<string, mixed>  $values  passed SubmissionValidator::rules()
     * @return NutritionSubmission|null null when the values equal the current or pending ones
     */
    public function execute(User $actor, MenuItem|Product $subject, array $values, ?UploadedFile $evidence): ?NutritionSubmission
    {
        $this->validator->assertSane($values);

        return DB::transaction(fn (): ?NutritionSubmission => $this->recorder->submit($subject, $values, $actor, 'dashboard', $evidence));
    }
}
