<?php

namespace App\Http\Requests\Auth;

use App\Enums\Position;
use App\Enums\Rank;
use App\Models\Division;
use App\Models\Member;
use App\Notifications\Channel\NotifyDivisionPendingDiscordRegistration;
use App\Services\AODForumService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DiscordRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->isPendingRegistration();
    }

    public function rules(): array
    {
        return [
            'username' => [
                'required', 'string', 'min:4', 'max:50', 'regex:/^[a-zA-Z0-9_]+$/',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (str_starts_with(strtolower($value), 'aod_')) {
                        $fail('Username cannot begin with "AOD_".');

                        return;
                    }

                    $lower = strtolower($value);
                    foreach (Rank::forbiddenNamePrefixes() as $prefix) {
                        if (str_starts_with($lower, $prefix)) {
                            $fail('Username cannot begin with a rank abbreviation.');

                            return;
                        }
                    }

                    $division = Division::find($this->input('division_id'));
                    $co       = $division?->members()
                        ->where('position', Position::COMMANDING_OFFICER)
                        ->first();

                    if ($co && app(AODForumService::class)->userExists($value, $co->clan_id)) {
                        $fail('This username is already taken on the forums. Please choose a different one.');
                    }
                },
            ],
            'date_of_birth' => [
                'required', 'date',
                'after:' . now()->subYears(120)->format('Y-m-d'),
                'before:' . now()->subYears(13)->format('Y-m-d'),
            ],
            'password'    => ['required', 'string', 'min:8', 'confirmed'],
            'division_id' => [
                'required',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (! Division::recruitable()->whereKey($value)->exists()) {
                        $fail('The selected division is not currently accepting applications.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'username.min'         => 'Username must be at least 4 characters.',
            'username.regex'       => 'Username may only contain letters, numbers, and underscores.',
            'date_of_birth.after'  => 'Please provide a valid date of birth.',
            'date_of_birth.before' => 'You must be at least 13 years old to join.',
        ];
    }

    public function persist(): void
    {
        $user              = auth()->user();
        $isFirstSubmission = ! $user->date_of_birth;

        $user->update([
            'name'           => $this->validated('username'),
            'forum_password' => $this->validated('password'),
        ]);

        $division = Division::findOrFail($this->validated('division_id'));

        $this->handleForumAccount($user, $division, $isFirstSubmission);

        $user->update([
            'date_of_birth'       => $this->validated('date_of_birth'),
            'pending_division_id' => $division->id,
        ]);

        if ($isFirstSubmission && ! $division->settings()->get('application_required', false)) {
            $division->notify(new NotifyDivisionPendingDiscordRegistration($user));
        }
    }

    private function handleForumAccount($user, Division $division, bool $isFirstSubmission): void
    {
        $co = $division->members()
            ->where('position', Position::COMMANDING_OFFICER)
            ->first();

        if (! $co) {
            throw ValidationException::withMessages([
                'division_id' => 'This division does not have a commanding officer. Please select a different division or contact an administrator.',
            ]);
        }

        $existingForumUser = app(AODForumService::class)->getUserByEmail($user->email);

        if ($existingForumUser) {
            if (Member::where('clan_id', (int) $existingForumUser->userid)->exists()) {
                throw ValidationException::withMessages([
                    'division_id' => 'A member with this forum account already exists. Please contact an administrator.',
                ]);
            }

            $user->update(['forum_password' => null]);

            return;
        }

        if ($isFirstSubmission) {
            $result = app(AODForumService::class)->createForumAccount(
                impersonatingMemberId: $co->clan_id,
                username: $this->validated('username'),
                email: $user->email,
                dateOfBirth: $this->validated('date_of_birth'),
                password: $user->forum_password,
                discordId: $user->discord_id,
            );

            if (! $result['success']) {
                Log::error('Forum account creation failed', [
                    'user_id'  => $user->id,
                    'username' => $this->validated('username'),
                    'error'    => $result['error'],
                ]);

                throw ValidationException::withMessages([
                    'username' => 'This username could not be registered on the forums. Please choose a different username.',
                ]);
            }

            $user->update(['forum_password' => null]);
        }
    }
}
