<?php

namespace Tests\Unit\Services;

use App\Models\DiscordTimeout;
use App\Models\Member;
use App\Models\User;
use App\Services\DiscordTimeoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiscordTimeoutServiceTest extends TestCase
{
    use RefreshDatabase;

    private DiscordTimeoutService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(DiscordTimeoutService::class);
    }

    #[Test]
    public function a_future_timeout_is_active(): void
    {
        $this->service->record('111', now()->addHour());

        $this->assertTrue($this->service->isTimedOut('111'));
    }

    #[Test]
    public function an_expired_timeout_is_not_active_without_any_cleanup(): void
    {
        DiscordTimeout::create(['discord_id' => '111', 'until' => now()->subSecond()]);

        $this->assertFalse($this->service->isTimedOut('111'));
    }

    #[Test]
    public function a_null_until_clears_the_timeout(): void
    {
        $this->service->record('111', now()->addHour());
        $this->service->record('111', null);

        $this->assertFalse($this->service->isTimedOut('111'));
        $this->assertDatabaseMissing('discord_timeouts', ['discord_id' => '111']);
    }

    #[Test]
    public function a_timeout_is_mirrored_on_the_member_for_the_bot_sync(): void
    {
        $member = Member::factory()->create(['discord_id' => '111']);
        $other  = Member::factory()->create(['discord_id' => '222']);
        $until  = now()->addHour()->startOfSecond();

        $this->service->record('111', $until);

        $this->assertTrue($member->fresh()->discord_timeout_until->equalTo($until));
        $this->assertNull($other->fresh()->discord_timeout_until);
    }

    #[Test]
    public function clearing_a_timeout_clears_the_member_mirror(): void
    {
        $member = Member::factory()->create(['discord_id' => '111']);

        $this->service->record('111', now()->addHour());
        $this->service->record('111', null);

        $this->assertNull($member->fresh()->discord_timeout_until);
    }

    #[Test]
    public function a_timeout_for_someone_without_a_member_is_still_recorded(): void
    {
        $this->service->record('999', now()->addHour());

        $this->assertTrue($this->service->isTimedOut('999'));
    }

    #[Test]
    public function a_past_until_clears_the_timeout(): void
    {
        $this->service->record('111', now()->addHour());
        $this->service->record('111', now()->subMinute());

        $this->assertFalse($this->service->isTimedOut('111'));
    }

    #[Test]
    public function recording_again_extends_the_same_row(): void
    {
        $this->service->record('111', now()->addHour());
        $this->service->record('111', now()->addDay());

        $this->assertSame(1, DiscordTimeout::count());
        $this->assertTrue(DiscordTimeout::first()->until->isAfter(now()->addHours(2)));
    }

    #[Test]
    public function an_unknown_or_empty_discord_id_is_never_timed_out(): void
    {
        $this->assertFalse($this->service->isTimedOut(null));
        $this->assertFalse($this->service->isTimedOut(''));
        $this->assertFalse($this->service->isTimedOut('999'));
    }

    #[Test]
    public function the_remember_token_rotates_only_when_a_timeout_begins(): void
    {
        $user = User::factory()->create(['discord_id' => '111', 'remember_token' => 'original']);

        $this->service->record('111', now()->addHour());
        $afterStart = $user->fresh()->remember_token;

        $this->service->record('111', now()->addDay());

        $this->assertNotSame('original', $afterStart);
        $this->assertSame($afterStart, $user->fresh()->remember_token);
    }

    #[Test]
    public function members_with_forum_accounts_are_pointed_at_forum_login(): void
    {
        User::factory()->create(['discord_id' => '111']);
        Member::factory()->create(['discord_id' => '222']);

        $this->assertSame(DiscordTimeoutService::FORUM_MESSAGE, $this->service->messageFor('222'));
    }

    #[Test]
    public function people_without_a_forum_account_get_the_generic_message(): void
    {
        User::factory()->pending()->create(['discord_id' => '333']);

        $this->assertSame(DiscordTimeoutService::GENERIC_MESSAGE, $this->service->messageFor('333'));
        $this->assertSame(DiscordTimeoutService::GENERIC_MESSAGE, $this->service->messageFor('unknown'));
    }
}
