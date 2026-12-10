<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Enums\SubmissionStatus;
use App\Modules\Nutrition\Events\MenuItemVerified;
use App\Modules\Nutrition\Exceptions\SelfReviewForbiddenException;
use App\Modules\Nutrition\Exceptions\SubmissionNotPendingException;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\NutritionServiceProvider;
use App\Modules\Nutrition\Services\NutritionAudit;
use Illuminate\Support\Facades\DB;

/**
 * Verify or reject a pending submission (decision N7, four-eyes). Verifying supersedes the
 * previous verified values and moves the subject's current pointer in the same transaction.
 */
final readonly class ReviewSubmission
{
    public function __construct(private NutritionAudit $audit) {}

    public function verify(User $actor, string $submissionId): NutritionSubmission
    {
        return DB::transaction(function () use ($actor, $submissionId): NutritionSubmission {
            $submission = $this->lockPending($actor, $submissionId);
            $class = NutritionServiceProvider::SUBJECT_TYPES[$submission->subject_type];
            $subject = $class::withTrashed()->lockForUpdate()->findOrFail($submission->subject_id);
            $previous = $subject->current_nutrition_id;

            if (is_string($previous) && $previous !== $submission->id) {
                NutritionSubmission::query()->whereKey($previous)->update(['status' => SubmissionStatus::Superseded->value]);
            }

            $submission->forceFill([
                'status' => SubmissionStatus::Verified,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            $class::withTrashed()->whereKey($subject->getKey())->toBase()->update(['current_nutrition_id' => $submission->id]);

            $this->audit->record($actor, $submission, 'nutrition.verified', ['subject_id' => $submission->subject_id, 'superseded_id' => $previous]);
            MenuItemVerified::dispatch($submission->id, $submission->subject_type, $submission->subject_id);

            return $submission;
        });
    }

    public function reject(User $actor, string $submissionId, string $reason): NutritionSubmission
    {
        return DB::transaction(function () use ($actor, $submissionId, $reason): NutritionSubmission {
            $submission = $this->lockPending($actor, $submissionId);

            $submission->forceFill([
                'status' => SubmissionStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $this->audit->record($actor, $submission, 'nutrition.rejected', ['subject_id' => $submission->subject_id]);

            return $submission;
        });
    }

    private function lockPending(User $actor, string $submissionId): NutritionSubmission
    {
        $submission = NutritionSubmission::query()->lockForUpdate()->findOrFail($submissionId);

        if ($submission->status !== SubmissionStatus::Pending) {
            throw new SubmissionNotPendingException;
        }

        if ($submission->submitted_by !== null && $submission->submitted_by === $actor->id) {
            throw new SelfReviewForbiddenException;
        }

        return $submission;
    }
}
