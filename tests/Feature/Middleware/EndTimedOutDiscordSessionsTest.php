<?php

namespace Tests\Feature\Middleware;

use App\Models\DiscordTimeout;
use App\Models\Member;
use App\Models\User;
use App\Services\AODForumService;
use App\Services\DiscordTimeoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class EndTimedOutDiscordSessionsTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private function discordUser(): User
    {
        $division = $this->createActiveDivision();

        return $this->createMemberWithUser(
            ['division_id' => $division->id, 'discord_id' => '800800800'],
            ['discord_id' => '800800800'],
        );
    }

    private function timeOut(string $until = '+1 hour'): void
    {
        DiscordTimeout::create(['discord_id' => '800800800', 'until' => now()->modify($until)]);
    }

    #[Test]
    public function a_discord_session_ends_while_the_user_is_timed_out(): void
    {
        $user = $this->discordUser();
        $this->timeOut();

        $this->actingAs($user)
            ->withSession(['auth_via' => 'discord'])
            ->get(route('home'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['discord' => DiscordTimeoutService::FORUM_MESSAGE]);

        $this->assertGuest();
    }

    #[Test]
    public function a_session_with_no_recorded_method_is_treated_as_discord(): void
    {
        $user = $this->discordUser();
        $this->timeOut();

        $this->actingAs($user)->get(route('home'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    #[Test]
    public function a_forum_session_survives_a_timeout(): void
    {
        $user = $this->discordUser();
        $this->timeOut();

        $this->actingAs($user)
            ->withSession(['auth_via' => 'forum'])
            ->get(route('home'))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function an_expired_timeout_leaves_the_session_alone(): void
    {
        $user = $this->discordUser();
        $this->timeOut('-1 minute');

        $this->actingAs($user)->withSession(['auth_via' => 'discord'])->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_user_without_a_timeout_is_unaffected(): void
    {
        $user = $this->discordUser();

        $this->actingAs($user)->withSession(['auth_via' => 'discord'])->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_user_without_a_linked_discord_account_is_unaffected(): void
    {
        $division = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id]);
        $this->timeOut();

        $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function an_admin_impersonating_a_timed_out_user_is_not_logged_out(): void
    {
        $user = $this->discordUser();
        $this->timeOut();

        $this->actingAs($user)
            ->withSession(['auth_via' => 'discord', 'impersonating' => true, 'impersonatingUser' => 1])
            ->get(route('home'))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function forum_login_marks_the_session_as_forum(): void
    {
        $member = Member::factory()->create(['clan_id' => 55555]);
        User::factory()->create(['member_id' => $member->id]);

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($identifier) => $identifier);
            $mock->shouldReceive('authenticate')->andReturn(['clan_id' => 55555, 'email' => 'test@example.com', 'roles' => [2]]);
        });

        $this->post('/login', ['username' => 'someone', 'password' => 'password']);

        $this->assertSame('forum', session('auth_via'));
    }

    #[Test]
    public function a_timed_out_user_who_signs_in_with_forum_credentials_stays_signed_in(): void
    {
        $member = Member::factory()->create(['clan_id' => 66666, 'discord_id' => '800800801']);
        $user   = User::factory()->create(['member_id' => $member->id, 'discord_id' => '800800801']);
        DiscordTimeout::create(['discord_id' => '800800801', 'until' => now()->addHour()]);

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($identifier) => $identifier);
            $mock->shouldReceive('authenticate')->andReturn(['clan_id' => 66666, 'email' => 'test@example.com', 'roles' => [2]]);
        });

        $this->post('/login', ['username' => 'someone', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->get(route('home'));
        $this->assertAuthenticatedAs($user);
    }
}
