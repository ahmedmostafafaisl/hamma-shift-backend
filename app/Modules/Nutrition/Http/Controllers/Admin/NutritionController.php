<?php

declare(strict_types=1);

namespace App\Modules\Nutrition\Http\Controllers\Admin;

use App\Modules\Identity\Models\User;
use App\Modules\Nutrition\Actions\ReviewSubmission;
use App\Modules\Nutrition\Actions\SubmitNutrition;
use App\Modules\Nutrition\Http\Requests\AdminListRequest;
use App\Modules\Nutrition\Http\Requests\RejectRequest;
use App\Modules\Nutrition\Http\Requests\SubmissionRequest;
use App\Modules\Nutrition\Http\Resources\SubmissionResource;
use App\Modules\Nutrition\Models\MenuItem;
use App\Modules\Nutrition\Models\NutritionSubmission;
use App\Modules\Nutrition\Models\Product;
use App\Modules\Nutrition\NutritionServiceProvider;
use App\Modules\Nutrition\Queries\AdminNutritionQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Submissions and the review queue (decisions N2, N7, N8). */
final class NutritionController
{
    /** 201 with the new submission, or 200 with `data: null` when the values did not change. */
    public function submit(SubmissionRequest $request, string $id, SubmitNutrition $action): JsonResponse
    {
        $subject = $request->routeIs('*.products.nutrition')
            ? Product::query()->findOrFail($id)
            : MenuItem::query()->findOrFail($id);
        $evidence = $request->file('evidence');

        $submission = $action->execute(self::actor($request), $subject, $request->values(), $evidence instanceof UploadedFile ? $evidence : null);

        if ($submission === null) {
            return response()->json(['data' => null, 'meta' => ['unchanged' => true]]);
        }

        return (new SubmissionResource($submission->load('media')))->response()->setStatusCode(201);
    }

    public function queue(AdminListRequest $request, AdminNutritionQuery $query): AnonymousResourceCollection
    {
        return SubmissionResource::collection($query->queue(self::actor($request), $request->queueFilters(), $request->perPage()));
    }

    public function history(AdminListRequest $request, string $type, string $id, AdminNutritionQuery $query): AnonymousResourceCollection
    {
        abort_unless(isset(NutritionServiceProvider::SUBJECT_TYPES[$type]), 404);

        return SubmissionResource::collection($query->history($type, $id, $request->perPage()));
    }

    public function verify(Request $request, string $id, ReviewSubmission $action): SubmissionResource
    {
        Gate::forUser($request->user())->authorize('verify', MenuItem::class);

        return new SubmissionResource($action->verify(self::actor($request), $id)->load('media'));
    }

    public function reject(RejectRequest $request, string $id, ReviewSubmission $action): SubmissionResource
    {
        return new SubmissionResource($action->reject(self::actor($request), $id, (string) $request->validated('reason'))->load('media'));
    }

    /** Evidence is private: streamed to reviewers, never given a public URL. */
    public function evidence(Request $request, string $id): StreamedResponse
    {
        Gate::forUser($request->user())->authorize('verify', MenuItem::class);
        $media = NutritionSubmission::query()->findOrFail($id)->getFirstMedia('evidence');
        abort_if($media === null, 404);

        return $media->toInlineResponse($request);
    }

    private static function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
