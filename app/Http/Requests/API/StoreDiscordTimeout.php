<?php

namespace App\Http\Requests\API;

use App\Services\DiscordTimeoutService;
use Illuminate\Foundation\Http\FormRequest;

class StoreDiscordTimeout extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'discord_id' => ['required', 'string', 'regex:/^\d{5,32}$/'],
            'until'      => [
                'nullable',
                'date',
                'before_or_equal:' . now()->addDays(DiscordTimeoutService::MAX_DAYS)->toIso8601String(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'until.before_or_equal' => 'A timeout cannot extend more than ' . DiscordTimeoutService::MAX_DAYS . ' days from now.',
        ];
    }
}
