<?php

declare(strict_types=1);

namespace App\Modules\HealthProfile\Http\Controllers\App;

use App\Modules\HealthProfile\Actions\AddEmergencyContact;
use App\Modules\HealthProfile\Actions\RemoveEmergencyContact;
use App\Modules\HealthProfile\Actions\UpdateEmergencyContact;
use App\Modules\HealthProfile\Enums\Relationship;
use App\Modules\HealthProfile\Http\Requests\EmergencyContactRequest;
use App\Modules\HealthProfile\Http\Resources\EmergencyContactResource;
use App\Modules\HealthProfile\Models\EmergencyContact;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class EmergencyContactController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return EmergencyContactResource::collection(
            EmergencyContact::query()->where('user_id', self::user($request)->id)->orderBy('position')->get(),
        );
    }

    public function store(EmergencyContactRequest $request, AddEmergencyContact $action): JsonResponse
    {
        $contact = $action->execute(
            self::user($request),
            (string) $request->string('name'),
            (string) $request->string('phone'),
            Relationship::from((string) $request->string('relationship')),
        );

        return (new EmergencyContactResource($contact))->response()->setStatusCode(201);
    }

    public function update(EmergencyContactRequest $request, string $contact, UpdateEmergencyContact $action): EmergencyContactResource
    {
        $user = self::user($request);
        $model = self::authorized($user, 'update', $contact);

        /** @var array{name?: string, phone?: string, relationship?: string, position?: int} $data */
        $data = $request->validated();

        return new EmergencyContactResource($action->execute($user, $model, $data));
    }

    public function destroy(Request $request, string $contact, RemoveEmergencyContact $action): Response
    {
        $action->execute(self::authorized(self::user($request), 'delete', $contact));

        return response()->noContent();
    }

    /** ADR-004: the policy decides; another user's contact is a 404. */
    private static function authorized(User $user, string $ability, string $id): EmergencyContact
    {
        $contact = EmergencyContact::query()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $contact);

        return $contact;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
