<?php

namespace App\Http\Requests\Auth;

use App\Models\Division;
use App\Models\DivisionApplication;
use App\Models\DivisionApplicationField;
use App\Models\Handle;
use App\Models\User;
use App\Notifications\Channel\NotifyDivisionPendingDiscordRegistration;
use App\Rules\HandleFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class DivisionApplicationRequest extends FormRequest
{
    private ?Division $division = null;

    public static function chosenDivision(User $user): ?Division
    {
        if (! $user->pending_division_id && ($sessionDivisionId = session()->pull('pending_division_id'))) {
            $user->update(['pending_division_id' => $sessionDivisionId]);
        }

        return $user->pendingDivision;
    }

    public function division(): ?Division
    {
        return $this->division;
    }

    public function rules(): array
    {
        if (! $this->division) {
            return [];
        }

        $rules = $this->division->applicationFields
            ->mapWithKeys(fn (DivisionApplicationField $field) => $this->fieldRules($field))
            ->all();

        $handles = $this->division->handles;

        if ($handles->isNotEmpty()) {
            $rules['handle_id']    = ['required', Rule::in($handles->pluck('id')->all())];
            $rules['handle_value'] = ['required', 'string', 'max:255', new HandleFormat($this->chosenHandle())];
        }

        return $rules;
    }

    public function messages(): array
    {
        $chosenHandle = $this->chosenHandle();
        $messages     = [
            'handle_id.required'    => 'Choose which one you play on.',
            'handle_value.required' => $chosenHandle ? "Your {$chosenHandle->label} is required." : 'Your handle is required.',
        ];

        foreach ($this->division->applicationFields ?? [] as $field) {
            $messages["field_{$field->id}_other.required"] = 'Write your answer for Other.';
        }

        return $messages;
    }

    public function persist(): void
    {
        $chosenHandle = $this->chosenHandle();

        $application = DivisionApplication::create([
            'user_id'        => $this->user()->id,
            'division_id'    => $this->division->id,
            'discord_avatar' => session()->pull('discord_avatar_hash'),
            'handle_id'      => $chosenHandle?->id,
            'handle_value'   => $chosenHandle ? $chosenHandle->normalize(trim($this->validated('handle_value'))) : null,
            'responses'      => $this->division->applicationFields
                ->mapWithKeys(fn (DivisionApplicationField $field) => [$field->id => [
                    ...$this->response($field),
                    ...($field->skip_archive ? ['skip_archive' => true] : []),
                ]])
                ->all(),
        ]);

        $this->division->notify(new NotifyDivisionPendingDiscordRegistration($this->user(), application: $application));
    }

    protected function prepareForValidation(): void
    {
        $user           = $this->user();
        $this->division = $user->isPendingRegistration() ? self::chosenDivision($user) : null;

        if ($this->division?->handles->count() === 1) {
            $this->merge(['handle_id' => $this->division->handles->first()->id]);
        }
    }

    private function chosenHandle(): ?Handle
    {
        return $this->division?->handles->firstWhere('id', (int) $this->input('handle_id'));
    }

    private function fieldRules(DivisionApplicationField $field): array
    {
        $key      = "field_{$field->id}";
        $presence = $field->required ? 'required' : 'nullable';

        if (! in_array($field->type, DivisionApplicationField::CHOICE_TYPES, true)) {
            return [$key => [$presence, 'string', 'max:500']];
        }

        $allowed = collect($field->options ?? [])->pluck('label')->all();
        $rules   = [];

        if ($field->acceptsOther()) {
            $allowed[] = DivisionApplicationField::OTHER;

            $rules["{$key}_other"] = [
                Rule::requiredIf(fn () => in_array(DivisionApplicationField::OTHER, Arr::wrap($this->input($key)), true)),
                'nullable',
                'string',
                'max:500',
            ];
        }

        if ($field->type === 'radio') {
            $rules[$key] = array_filter([$presence, 'string', $allowed ? Rule::in($allowed) : null]);
        } else {
            $rules[$key] = array_filter([$presence, 'array', $field->required ? 'min:1' : null]);

            if ($allowed) {
                $rules["{$key}.*"] = ['string', Rule::in($allowed)];
            }
        }

        return $rules;
    }

    private function response(DivisionApplicationField $field): array
    {
        $key   = "field_{$field->id}";
        $value = $this->validated($key);

        if (! in_array(DivisionApplicationField::OTHER, Arr::wrap($value), true)) {
            return ['label' => $field->label, 'value' => $value];
        }

        $other    = trim($this->validated("{$key}_other"));
        $replaced = array_map(
            fn (string $choice) => $choice === DivisionApplicationField::OTHER ? "Other: {$other}" : $choice,
            Arr::wrap($value),
        );

        return [
            'label' => $field->label,
            'value' => is_array($value) ? $replaced : $replaced[0],
            'other' => $other,
        ];
    }
}
