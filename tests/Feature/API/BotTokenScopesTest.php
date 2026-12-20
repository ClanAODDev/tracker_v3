<?php

namespace Tests\Feature\API;

use App\Enums\ApiScope;
use App\Enums\Position;
use App\Enums\Role;
use App\Models\DiscordTimeout;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class BotTokenScopesTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private const BOT_SCOPES = ['division:read', 'division:read-advanced', 'division:write', 'discord:timeout'];

    private const LEADER_DISCORD_ID = '223456789012345678';

    private function owner(): User
    {
        $division = $this->createActiveDivision();

        return $this->createMemberWithUser(['division_id' => $division->id], ['role' => Role::ADMIN]);
    }

    private function tokenWith(array $scopes): string
    {
        return $this->owner()->createToken('bot', $scopes)->plainTextToken;
    }

    private function divisionWithLeader()
    {
        $division = $this->createActiveDivision();

        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'discord_id'  => self::LEADER_DISCORD_ID,
        ]);

        return $division;
    }

    private function leaderDiscordIds(string $token): array
    {
        $response = $this->withToken($token)
            ->getJson(route('v1.divisions.index', ['include-shutdown' => '', 'include-settings' => '']))
            ->assertOk();

        return collect($response->json('data'))
            ->flatMap(fn (array $division) => $division['leadership'] ?? [])
            ->pluck('discord_id')
            ->filter()
            ->all();
    }

    #[Test]
    public function every_bot_scope_is_a_scope_an_admin_can_still_mint(): void
    {
        $offered = array_map(fn (ApiScope $scope) => $scope->value, ApiScope::availableFor($this->owner()));

        $this->assertSame([], array_diff(self::BOT_SCOPES, $offered));
    }

    #[Test]
    public function the_bot_scope_set_loads_divisions_with_leader_discord_ids(): void
    {
        $this->divisionWithLeader();

        $this->assertContains(self::LEADER_DISCORD_ID, $this->leaderDiscordIds($this->tokenWith(self::BOT_SCOPES)));
    }

    #[Test]
    public function the_bot_scope_set_can_update_division_channels(): void
    {
        $division = $this->createActiveDivision();

        $this->withToken($this->tokenWith(self::BOT_SCOPES))
            ->postJson(route('v1.divisions.update', $division->slug), [
                'division_channel' => '323456789012345678',
                'officer_channel'  => '423456789012345678',
                'member_channel'   => '523456789012345678',
            ])
            ->assertStatus(202);

        $this->assertSame('323456789012345678', $division->fresh()->division_channel);
    }

    #[Test]
    public function the_bot_scope_set_can_report_a_timeout(): void
    {
        $this->withToken($this->tokenWith(self::BOT_SCOPES))
            ->postJson(route('v1.discord_timeouts.store'), [
                'discord_id' => '623456789012345678',
                'until'      => now()->addHour()->toIso8601String(),
            ])
            ->assertNoContent();

        $this->assertTrue(DiscordTimeout::where('discord_id', '623456789012345678')->exists());
    }

    #[Test]
    public function without_read_advanced_leader_discord_ids_are_hidden(): void
    {
        $this->divisionWithLeader();

        $scopes = array_values(array_diff(self::BOT_SCOPES, ['division:read-advanced']));

        $this->assertNotContains(self::LEADER_DISCORD_ID, $this->leaderDiscordIds($this->tokenWith($scopes)));
    }

    #[Test]
    public function without_the_timeout_scope_a_timeout_cannot_be_reported(): void
    {
        $scopes = array_values(array_diff(self::BOT_SCOPES, ['discord:timeout']));

        $this->withToken($this->tokenWith($scopes))
            ->postJson(route('v1.discord_timeouts.store'), [
                'discord_id' => '623456789012345678',
                'until'      => now()->addHour()->toIso8601String(),
            ])
            ->assertForbidden();
    }

    #[Test]
    public function without_the_write_scope_division_channels_cannot_be_updated(): void
    {
        $division = $this->createActiveDivision();
        $scopes   = array_values(array_diff(self::BOT_SCOPES, ['division:write']));

        $this->withToken($this->tokenWith($scopes))
            ->postJson(route('v1.divisions.update', $division->slug), ['division_channel' => '323456789012345678'])
            ->assertForbidden();
    }
}
