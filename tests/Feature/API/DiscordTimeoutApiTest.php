<?php

namespace Tests\Feature\API;

use App\Enums\Ability;
use App\Enums\Role;
use App\Models\DiscordTimeout;
use App\Models\User;
use App\Models\UserAbility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DiscordTimeoutApiTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private function botToken(array $scopes = ['discord:timeout']): string
    {
        $division = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id], ['role' => Role::ADMIN]);
        UserAbility::create(['user_id' => $user->id, 'ability' => Ability::UseAdvancedApiScopes->value, 'reason' => 'test']);

        return $user->createToken('bot', $scopes)->plainTextToken;
    }

    private function report(string $token, array $payload)
    {
        return $this->withToken($token)->postJson(route('v1.discord_timeouts.store'), $payload);
    }

    #[Test]
    public function it_records_a_timeout(): void
    {
        $until = now()->addDays(2)->startOfSecond();

        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => $until->toIso8601String()])
            ->assertNoContent();

        $this->assertTrue(DiscordTimeout::where('discord_id', '123456789012345678')->first()->until->equalTo($until));
    }

    #[Test]
    public function it_treats_a_utc_until_as_the_same_instant_in_the_app_timezone(): void
    {
        $until = now()->addMinutes(5)->startOfSecond();

        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => $until->copy()->utc()->format('Y-m-d\TH:i:s.v\Z')])
            ->assertNoContent();

        $stored = DiscordTimeout::where('discord_id', '123456789012345678')->first();

        $this->assertTrue($stored->until->equalTo($until));
        $this->assertTrue(DiscordTimeout::query()->active()->exists());
        $this->assertLessThanOrEqual(300, now()->diffInSeconds($stored->until));
    }

    #[Test]
    public function a_null_until_clears_the_timeout(): void
    {
        DiscordTimeout::create(['discord_id' => '123456789012345678', 'until' => now()->addDay()]);

        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => null])->assertNoContent();

        $this->assertDatabaseCount('discord_timeouts', 0);
    }

    #[Test]
    public function a_past_until_clears_the_timeout(): void
    {
        DiscordTimeout::create(['discord_id' => '123456789012345678', 'until' => now()->addDay()]);

        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => now()->subDay()->toIso8601String()])
            ->assertNoContent();

        $this->assertDatabaseCount('discord_timeouts', 0);
    }

    #[Test]
    public function an_indefinite_or_far_future_timeout_is_rejected(): void
    {
        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => '9999-12-31T00:00:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('until');

        $this->report($this->botToken(), ['discord_id' => '123456789012345678', 'until' => now()->addDays(60)->toIso8601String()])
            ->assertUnprocessable();

        $this->assertDatabaseCount('discord_timeouts', 0);
    }

    #[Test]
    public function a_non_numeric_discord_id_is_rejected(): void
    {
        $this->report($this->botToken(), ['discord_id' => 'abc', 'until' => now()->addDay()->toIso8601String()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('discord_id');
    }

    #[Test]
    public function a_token_without_the_scope_is_forbidden(): void
    {
        $this->report($this->botToken(['clan:read']), ['discord_id' => '123456789012345678', 'until' => now()->addDay()->toIso8601String()])
            ->assertForbidden();

        $this->assertDatabaseCount('discord_timeouts', 0);
    }

    #[Test]
    public function the_scope_stops_working_once_its_owner_loses_advanced_access(): void
    {
        $token = $this->botToken();
        User::query()->update(['role' => Role::OFFICER]);
        UserAbility::query()->delete();

        $this->report($token, ['discord_id' => '123456789012345678', 'until' => now()->addDay()->toIso8601String()])
            ->assertForbidden();
    }

    #[Test]
    public function an_unauthenticated_request_is_rejected(): void
    {
        $this->postJson(route('v1.discord_timeouts.store'), ['discord_id' => '123456789012345678'])
            ->assertUnauthorized();
    }
}
