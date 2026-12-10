<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\Category;
use App\Modules\Notifications\Models\Broadcast;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Decision NT4: both languages, title ≤ 80, body ≤ 300; link to an app screen or an https URL. */
final class BroadcastRequest extends FormRequest
{
    public const SCREENS = ['outlet', 'menu_item', 'diary_day', 'article', 'url'];

    public function authorize(): bool
    {
        $user = $this->user();
        $category = Category::tryFrom((string) $this->input('category', ''));

        if ($category === null && is_string($this->route('id'))) {
            $category = Broadcast::query()->find($this->route('id'))?->category;
        }

        return $user instanceof User && $user->can('send', [Broadcast::class, $category]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'category' => [$required, Rule::in(['announcements', 'tips', 'safety'])],
            'title' => [$required, 'array:ar,en'],
            'title.ar' => ['required_with:title', 'string', 'max:80'],
            'title.en' => ['required_with:title', 'string', 'max:80'],
            'body' => [$required, 'array:ar,en'],
            'body.ar' => ['required_with:body', 'string', 'max:300'],
            'body.en' => ['required_with:body', 'string', 'max:300'],
            'link' => ['sometimes', 'nullable', 'array:screen,id,url'],
            'link.screen' => ['exclude_without:link', 'required', Rule::in(self::SCREENS)],
            'link.id' => ['exclude_without:link', 'required_unless:link.screen,url', 'prohibited_if:link.screen,url', 'string', 'max:26'],
            'link.url' => ['exclude_without:link', 'required_if:link.screen,url', 'prohibited_unless:link.screen,url', 'url:https', 'max:500'],
            'audience' => ['sometimes', 'array:locale'],
            'audience.locale' => ['sometimes', 'nullable', Rule::in(['ar', 'en'])],
            'scheduled_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'before_or_equal:'.now()->addDays(30)->toIso8601String()],
        ];
    }
}
