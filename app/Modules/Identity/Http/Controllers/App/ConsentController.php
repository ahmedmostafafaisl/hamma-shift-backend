<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers\App;

use App\Modules\Identity\Actions\GrantConsent;
use App\Modules\Identity\Actions\WithdrawConsent;
use App\Modules\Identity\Enums\ConsentPurpose;
use App\Modules\Identity\Http\Requests\GrantConsentRequest;
use App\Modules\Identity\Http\Resources\ConsentResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** /me/consents (ADR-007). The route only accepts the managed purposes. */
final class ConsentController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = self::user($request);

        return ConsentResource::collection(array_map(
            fn (ConsentPurpose $purpose): array => ['purpose' => $purpose, 'consent' => $user->activeConsent($purpose)],
            ConsentPurpose::managed(),
        ));
    }

    public function grant(GrantConsentRequest $request, string $purpose, GrantConsent $action): ConsentResource
    {
        $purpose = ConsentPurpose::from($purpose);
        $consent = $action->execute(
            self::user($request),
            $purpose,
            (string) $request->string('policy_version'),
            $request->bearerToken() !== null ? 'app' : 'web',
        );

        return new ConsentResource(['purpose' => $purpose, 'consent' => $consent]);
    }

    public function withdraw(Request $request, string $purpose, WithdrawConsent $action): Response
    {
        $action->execute(self::user($request), ConsentPurpose::from($purpose));

        return response()->noContent();
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
