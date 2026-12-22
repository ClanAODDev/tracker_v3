<?php

namespace Tests\Feature\Controllers;

use App\Enums\ForumGroup;
use App\Enums\Position;
use App\Enums\Role;
use App\Models\DiscordTimeout;
use App\Models\Division;
use App\Models\DivisionApplication;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Channel\NotifyDivisionPendingDiscordRegistration;
use App\Services\AODForumService;
use App\Services\DiscordTimeoutService;
use App\Services\ForumProcedureService;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiscordAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function mockDiscordUser(array $attributes = []): void
    {
        $defaults = [
            'id'       => '123456789',
            'nickname' => 'TestUser',
            'name'     => 'Test User',
            'email'    => 'test@discord.com',
        ];

        $attributes = array_merge($defaults, $attributes);

        $socialiteUser = Mockery::mock(SocialiteUser::class);
        $socialiteUser->shouldReceive('getId')->andReturn($attributes['id']);
        $socialiteUser->shouldReceive('getNickname')->andReturn($attributes['nickname']);
        $socialiteUser->shouldReceive('getName')->andReturn($attributes['name']);
        $socialiteUser->shouldReceive('getEmail')->andReturn($attributes['email']);
        $socialiteUser->shouldReceive('getRaw')->andReturn(['avatar' => $attributes['avatar'] ?? null]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')
            ->with('discord')
            ->andReturn($provider);
    }

    #[Test]
    public function discord_redirect_redirects_to_discord(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('redirect')
            ->andReturn(redirect('https://discord.com/oauth2/authorize'));

        Socialite::shouldReceive('driver')
            ->with('discord')
            ->andReturn($provider);

        $response = $this->get(route('auth.discord'));

        $response->assertRedirect();
    }

    #[Test]
    public function discord_callback_creates_pending_user_for_unknown_discord_id(): void
    {
        $this->mockDiscordUser([
            'id'       => '999888777',
            'nickname' => 'NewUser',
            'email'    => 'new@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $this->assertDatabaseHas('users', [
            'discord_id'       => '999888777',
            'discord_username' => 'NewUser',
            'email'            => 'new@discord.com',
            'member_id'        => null,
        ]);

        $response->assertRedirect(route('auth.discord.pending'));
    }

    #[Test]
    public function discord_callback_finds_existing_member_by_discord_id(): void
    {
        $member = Member::factory()->create(['discord_id' => '111222333']);

        $this->mockDiscordUser([
            'id'       => '111222333',
            'nickname' => 'ExistingMember',
            'email'    => 'existing@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $user = User::where('member_id', $member->id)->first();
        $this->assertNotNull($user);
        $this->assertEquals('111222333', $user->discord_id);
        $this->assertAuthenticated();

        $response->assertRedirect('/');
    }

    #[Test]
    public function discord_callback_prefers_the_active_member_when_a_discord_id_is_shared(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create(['discord_id' => '111222333', 'division_id' => 0]);
        $active = Member::factory()->create(['discord_id' => '111222333', 'division_id' => $division->id]);
        Member::factory()->create(['discord_id' => '111222333', 'division_id' => 0]);

        $this->mockDiscordUser([
            'id'       => '111222333',
            'nickname' => 'Returning',
            'email'    => 'returning@discord.com',
        ]);

        $this->get(route('auth.discord.callback'));

        $this->assertSame($active->id, auth()->user()->member_id);
    }

    #[Test]
    public function discord_callback_uses_existing_user_with_discord_id(): void
    {
        $member = Member::factory()->create(['discord_id' => '777888999']);
        $user   = User::factory()->create([
            'member_id'        => $member->id,
            'discord_id'       => '777888999',
            'discord_username' => 'existinguser',
        ]);

        $this->mockDiscordUser([
            'id'    => '777888999',
            'email' => 'new@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/');
    }

    #[Test]
    public function a_timed_out_existing_user_cannot_sign_in_with_discord(): void
    {
        $member = Member::factory()->create(['discord_id' => '700700700']);
        $user   = User::factory()->create(['member_id' => $member->id, 'discord_id' => '700700700']);
        DiscordTimeout::create(['discord_id' => '700700700', 'until' => now()->addHour()]);

        $this->mockDiscordUser(['id' => '700700700']);

        $this->get(route('auth.discord.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['discord' => DiscordTimeoutService::FORUM_MESSAGE]);

        $this->assertGuest();
        $this->assertNotNull($user->fresh());
    }

    #[Test]
    public function a_timed_out_member_without_a_user_cannot_sign_in_with_discord(): void
    {
        Member::factory()->create(['discord_id' => '700700701', 'division_id' => 1]);
        DiscordTimeout::create(['discord_id' => '700700701', 'until' => now()->addHour()]);

        $this->mockDiscordUser(['id' => '700700701']);

        $this->get(route('auth.discord.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['discord' => DiscordTimeoutService::FORUM_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['discord_id' => '700700701']);
    }

    #[Test]
    public function a_timed_out_stranger_is_not_registered_as_a_pending_user(): void
    {
        DiscordTimeout::create(['discord_id' => '700700702', 'until' => now()->addHour()]);

        $this->mockDiscordUser(['id' => '700700702', 'email' => 'stranger@discord.com']);

        $this->get(route('auth.discord.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['discord' => DiscordTimeoutService::GENERIC_MESSAGE]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['discord_id' => '700700702']);
    }

    #[Test]
    public function a_timed_out_pending_user_gets_the_generic_message(): void
    {
        User::factory()->pending()->create(['discord_id' => '700700703']);
        DiscordTimeout::create(['discord_id' => '700700703', 'until' => now()->addHour()]);

        $this->mockDiscordUser(['id' => '700700703']);

        $this->get(route('auth.discord.callback'))
            ->assertSessionHasErrors(['discord' => DiscordTimeoutService::GENERIC_MESSAGE]);

        $this->assertGuest();
    }

    #[Test]
    public function a_blocked_discord_sign_in_makes_no_forum_or_profile_writes(): void
    {
        $member = Member::factory()->create(['discord_id' => '700700704', 'discord_avatar' => null]);
        $user   = User::factory()->create(['member_id' => $member->id, 'discord_id' => '700700704', 'discord_avatar' => 'old']);
        DiscordTimeout::create(['discord_id' => '700700704', 'until' => now()->addHour()]);

        $this->mock(ForumProcedureService::class)->shouldNotReceive('setDiscordInfo');
        $this->mockDiscordUser(['id' => '700700704', 'avatar' => 'newhash']);

        $this->get(route('auth.discord.callback'));

        $this->assertSame('old', $user->fresh()->discord_avatar);
    }

    #[Test]
    public function discord_sign_in_marks_the_session_as_discord(): void
    {
        $member = Member::factory()->create(['discord_id' => '700700706']);
        User::factory()->create(['member_id' => $member->id, 'discord_id' => '700700706']);

        $this->mockDiscordUser(['id' => '700700706']);

        $this->get(route('auth.discord.callback'));

        $this->assertSame('discord', session('auth_via'));
    }

    #[Test]
    public function an_expired_timeout_no_longer_blocks_discord_sign_in(): void
    {
        $member = Member::factory()->create(['discord_id' => '700700705']);
        $user   = User::factory()->create(['member_id' => $member->id, 'discord_id' => '700700705']);
        DiscordTimeout::create(['discord_id' => '700700705', 'until' => now()->subMinute()]);

        $this->mockDiscordUser(['id' => '700700705']);

        $this->get(route('auth.discord.callback'))->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function discord_callback_redirects_pending_user_to_pending_page(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'       => '555666777',
            'discord_username' => 'pendinguser',
        ]);

        $this->mockDiscordUser([
            'id'    => '555666777',
            'email' => 'pending@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('auth.discord.pending'));
    }

    #[Test]
    public function discord_callback_rejects_new_user_without_email(): void
    {
        $this->mockDiscordUser([
            'id'       => '123123123',
            'nickname' => 'NoEmail',
            'email'    => null,
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('discord');

        $this->assertDatabaseMissing('users', ['discord_id' => '123123123']);
    }

    #[Test]
    public function discord_callback_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->mockDiscordUser([
            'id'       => '321321321',
            'nickname' => 'DupeEmail',
            'email'    => 'taken@example.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('discord');

        $this->assertDatabaseMissing('users', ['discord_id' => '321321321']);
    }

    #[Test]
    public function discord_callback_sanitizes_username(): void
    {
        $this->mockDiscordUser([
            'id'       => '444555666',
            'nickname' => 'Test@User#123!',
            'email'    => 'test@example.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $user = User::where('discord_id', '444555666')->first();
        $this->assertEquals('TestUser123', $user->name);

        $response->assertRedirect(route('auth.discord.pending'));
    }

    #[Test]
    public function discord_callback_uses_name_when_nickname_null(): void
    {
        $this->mockDiscordUser([
            'id'       => '666777888',
            'nickname' => null,
            'name'     => 'DiscordName',
            'email'    => 'name@example.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $user = User::where('discord_id', '666777888')->first();
        $this->assertEquals('DiscordName', $user->discord_username);

        $response->assertRedirect(route('auth.discord.pending'));
    }

    #[Test]
    public function discord_callback_links_discord_to_existing_member_user(): void
    {
        $member = Member::factory()->create(['discord_id' => '888999000']);
        $user   = User::factory()->create([
            'member_id' => $member->id,
            'email'     => 'existing@example.com',
        ]);

        $this->mockDiscordUser([
            'id'       => '888999000',
            'nickname' => 'LinkedUser',
            'email'    => 'new@discord.com',
        ]);

        $this->get(route('auth.discord.callback'));

        $user->refresh();
        $this->assertEquals('888999000', $user->discord_id);
        $this->assertEquals('LinkedUser', $user->discord_username);
    }

    #[Test]
    public function discord_callback_preserves_existing_member_avatar_when_none_provided(): void
    {
        $member = Member::factory()->create([
            'discord_id'     => '222333444',
            'discord_avatar' => 'existingHash',
        ]);

        $this->mockDiscordUser([
            'id'       => '222333444',
            'nickname' => 'NoAvatarUser',
            'email'    => 'noavatar2@discord.com',
            'avatar'   => null,
        ]);

        $this->get(route('auth.discord.callback'));

        $member->refresh();
        $this->assertEquals('existingHash', $member->discord_avatar);
    }

    #[Test]
    public function discord_callback_stores_avatar_for_new_pending_user(): void
    {
        $this->mockDiscordUser([
            'id'       => '333444555',
            'nickname' => 'AvatarUser',
            'email'    => 'avatar@discord.com',
            'avatar'   => 'freshHash123',
        ]);

        $this->get(route('auth.discord.callback'));

        $this->assertDatabaseHas('users', [
            'discord_id'     => '333444555',
            'discord_avatar' => 'freshHash123',
        ]);
    }

    #[Test]
    public function discord_callback_refreshes_avatar_for_pending_user_on_relogin(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '444555666',
            'discord_avatar' => 'oldHash',
        ]);

        $this->mockDiscordUser([
            'id'       => '444555666',
            'nickname' => $user->discord_username,
            'email'    => $user->email,
            'avatar'   => 'newHash',
        ]);

        $this->get(route('auth.discord.callback'));

        $this->assertEquals('newHash', $user->fresh()->discord_avatar);
    }

    #[Test]
    public function pending_page_requires_authentication(): void
    {
        $response = $this->get(route('auth.discord.pending'));

        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function pending_page_redirects_completed_users_to_home(): void
    {
        $member = Member::factory()->create();
        $user   = User::factory()->create([
            'member_id'  => $member->id,
            'discord_id' => '123456789',
        ]);

        $response = $this->actingAs($user)->get(route('auth.discord.pending'));

        $response->assertRedirect('/');
    }

    #[Test]
    public function pending_page_displays_for_pending_users(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'       => '123456789',
            'discord_username' => 'PendingUser',
        ]);

        $response = $this->actingAs($user)->get(route('auth.discord.pending'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('auth/discord-pending')
            ->where('discordUsername', 'PendingUser')
            ->has('divisions'));
    }

    #[Test]
    public function pending_page_hides_shutdown_divisions(): void
    {
        $active   = Division::factory()->create(['name' => 'Active Division']);
        $shutdown = Division::factory()->create(['name' => 'Shutdown Division', 'shutdown_at' => now()]);

        $user = User::factory()->pending()->create([
            'discord_id'       => '123456789',
            'discord_username' => 'PendingUser',
        ]);

        $response = $this->actingAs($user)->get(route('auth.discord.pending'));

        $response->assertOk();
        $names = collect($response->inertiaProps()['divisions'])->pluck('name');

        $this->assertContains($active->name, $names);
        $this->assertNotContains($shutdown->name, $names);
    }

    #[Test]
    public function user_is_pending_registration_returns_true_for_discord_only(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id' => '123456789',
        ]);

        $this->assertTrue($user->isPendingRegistration());
    }

    #[Test]
    public function user_is_pending_registration_returns_false_for_linked_member(): void
    {
        $member = Member::factory()->create();
        $user   = User::factory()->create([
            'discord_id' => '123456789',
            'member_id'  => $member->id,
        ]);

        $this->assertFalse($user->isPendingRegistration());
    }

    #[Test]
    public function user_has_member_returns_correct_value(): void
    {
        $member            = Member::factory()->create();
        $userWithMember    = User::factory()->create(['member_id' => $member->id]);
        $userWithoutMember = User::factory()->pending()->create();

        $this->assertTrue($userWithMember->hasMember());
        $this->assertFalse($userWithoutMember->hasMember());
    }

    #[Test]
    public function pending_user_is_redirected_to_pending_page_on_other_routes(): void
    {
        $user = User::factory()->pending()->create();

        $response = $this->actingAs($user)->get('/home');

        $response->assertRedirect(route('auth.discord.pending'));
    }

    #[Test]
    public function pending_user_can_logout(): void
    {
        $user = User::factory()->pending()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function pending_discord_scope_returns_only_pending_users(): void
    {
        $member = Member::factory()->create();
        User::factory()->create(['member_id' => $member->id, 'discord_id' => '111']);
        User::factory()->create(['member_id' => null, 'discord_id' => null]);
        $pendingUser1 = User::factory()->pending()->create();
        $pendingUser2 = User::factory()->pending()->create();

        $pendingUsers = User::pendingDiscord()->get();

        $this->assertCount(2, $pendingUsers);
        $this->assertTrue($pendingUsers->contains($pendingUser1));
        $this->assertTrue($pendingUsers->contains($pendingUser2));
    }

    #[Test]
    public function discord_callback_syncs_forum_roles_for_new_user(): void
    {
        $member = Member::factory()->create([
            'discord_id' => '123456789',
            'clan_id'    => 99999,
        ]);

        $this->mockDiscordUser([
            'id'       => '123456789',
            'nickname' => 'SeniorLeader',
            'email'    => 'leader@example.com',
        ]);

        $this->mock(ForumProcedureService::class, function ($mock) {
            $mock->shouldReceive('getUser')
                ->with(99999)
                ->andReturn((object) [
                    'usergroupid'    => ForumGroup::SERGEANT->value,
                    'membergroupids' => '',
                ]);
        });

        $this->get(route('auth.discord.callback'));

        $user = User::where('member_id', $member->id)->first();
        $this->assertNotNull($user);
        $this->assertEquals(Role::SENIOR_LEADER, $user->role);
    }

    #[Test]
    public function discord_callback_syncs_forum_roles_for_existing_user(): void
    {
        $member = Member::factory()->create([
            'discord_id' => '987654321',
            'clan_id'    => 88888,
        ]);
        $user = User::factory()->create([
            'member_id'  => $member->id,
            'discord_id' => '987654321',
            'role'       => Role::MEMBER,
        ]);

        $this->mockDiscordUser([
            'id'       => '987654321',
            'nickname' => 'PromotedOfficer',
            'email'    => 'officer@example.com',
        ]);

        $this->mock(ForumProcedureService::class, function ($mock) {
            $mock->shouldReceive('getUser')
                ->with(88888)
                ->andReturn((object) [
                    'usergroupid'    => ForumGroup::ADMIN->value,
                    'membergroupids' => '',
                ]);
        });

        $this->get(route('auth.discord.callback'));

        $user->refresh();
        $this->assertEquals(Role::ADMIN, $user->role);
    }

    #[Test]
    public function discord_callback_uses_cached_groups_when_forum_lookup_fails(): void
    {
        $member = Member::factory()->create([
            'discord_id' => '123456789',
            'clan_id'    => 99998,
            'groups'     => [ForumGroup::ADMIN->value],
        ]);

        $this->mockDiscordUser([
            'id'       => '123456789',
            'nickname' => 'CachedAdmin',
            'email'    => 'cached@example.com',
        ]);

        $this->mock(ForumProcedureService::class, function ($mock) {
            $mock->shouldReceive('getUser')
                ->with(99998)
                ->andReturnNull();
        });

        $this->get(route('auth.discord.callback'));

        $user = User::where('member_id', $member->id)->first();
        $this->assertEquals(Role::ADMIN, $user->role);
    }

    #[Test]
    public function discord_callback_skips_role_sync_when_forum_fails_and_no_cached_groups(): void
    {
        $member = Member::factory()->create([
            'discord_id' => '111222444',
            'clan_id'    => 77777,
            'groups'     => null,
        ]);
        $user = User::factory()->create([
            'member_id'  => $member->id,
            'discord_id' => '111222444',
            'role'       => Role::MEMBER,
        ]);

        $this->mockDiscordUser([
            'id'    => '111222444',
            'email' => 'nogroupmember@example.com',
        ]);

        $this->mock(ForumProcedureService::class, function ($mock) {
            $mock->shouldReceive('getUser')
                ->with(77777)
                ->andReturnNull();
        });

        $this->get(route('auth.discord.callback'));

        $user->refresh();
        $this->assertEquals(Role::MEMBER, $user->role);
    }

    #[Test]
    public function discord_callback_stores_forum_groups_as_array_on_member(): void
    {
        $member = Member::factory()->create([
            'discord_id' => '444555777',
            'clan_id'    => 55555,
        ]);

        $this->mockDiscordUser([
            'id'       => '444555777',
            'nickname' => 'StoredGroups',
            'email'    => 'groups@example.com',
        ]);

        $this->mock(ForumProcedureService::class, function ($mock) {
            $mock->shouldReceive('getUser')
                ->with(55555)
                ->andReturn((object) [
                    'usergroupid'    => ForumGroup::ADMIN->value,
                    'membergroupids' => '',
                ]);
        });

        $this->get(route('auth.discord.callback'));

        $member->refresh();
        $this->assertIsArray($member->groups);
        $this->assertContains(ForumGroup::ADMIN->value, $member->groups);
    }

    #[Test]
    public function discord_registration_queues_notification_when_division_selected(): void
    {
        Notification::fake();

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')
            ->andReturn((object) ['userid' => 99999]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'       => '123456789',
            'discord_username' => 'TestRecruit',
            'date_of_birth'    => null,
            'forum_password'   => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TestRecruit',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertRedirect();

        Notification::assertSentTo($division, NotifyDivisionPendingDiscordRegistration::class);
    }

    #[Test]
    public function discord_registration_does_not_queue_notification_without_division(): void
    {
        Notification::fake();

        $user = User::factory()->pending()->create([
            'discord_id'       => '123456789',
            'discord_username' => 'TestRecruit',
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
            ])
            ->assertRedirect();

        Notification::assertNothingSent();
    }

    #[Test]
    public function discord_registration_rejects_date_of_birth_under_13(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'YoungUser',
                'date_of_birth'         => now()->subYears(12)->format('Y-m-d'),
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('date_of_birth');
    }

    #[Test]
    public function discord_registration_rejects_unrealistically_old_date_of_birth(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'AncientUser',
                'date_of_birth'         => '1850-01-01',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('date_of_birth');
    }

    #[Test]
    public function discord_registration_rejects_future_date_of_birth(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'FutureUser',
                'date_of_birth'         => now()->addYear()->format('Y-m-d'),
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('date_of_birth');
    }

    #[Test]
    public function discord_registration_accepts_valid_date_of_birth(): void
    {
        Notification::fake();

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')
            ->andReturn((object) ['userid' => 99999]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'ValidUser',
                'date_of_birth'         => '1995-06-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    #[Test]
    public function the_chosen_division_survives_a_new_session(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '123456780',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        $division->settings()->set('application_required', true);
        $division->save();
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')->andReturn((object) ['userid' => 99998]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'ReturningUser',
                'date_of_birth'         => '1995-06-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame($division->id, $user->fresh()->pending_division_id);

        $this->flushSession();

        $this->actingAs($user->fresh())
            ->get(route('auth.discord.pending'))
            ->assertInertia(fn ($page) => $page
                ->where('needsRegistration', false)
                ->has('applicationFields', $division->applicationFields->count()));

        $this->actingAs($user->fresh())
            ->post(route('auth.discord.application'), $this->buildApplicationPayload($division))
            ->assertSessionHasNoErrors();

        $this->assertSame($division->id, DivisionApplication::where('user_id', $user->id)->value('division_id'));
    }

    #[Test]
    public function a_division_chosen_before_the_upgrade_is_copied_from_the_session(): void
    {
        $division = Division::factory()->create(['active' => true]);
        $user     = User::factory()->pending()->create(['discord_id' => '123456781', 'pending_division_id' => null]);

        $this->actingAs($user)
            ->withSession(['pending_division_id' => $division->id])
            ->get(route('auth.discord.pending'))
            ->assertOk();

        $this->assertSame($division->id, $user->fresh()->pending_division_id);
    }

    #[Test]
    public function discord_registration_rejects_invalid_date_format(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'BadDateUser',
                'date_of_birth'         => 'not-a-date',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('date_of_birth');
    }

    #[Test]
    public function discord_registration_rejects_username_already_taken_on_forums(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')
            ->with('TakenName', 12345)
            ->andReturn(true);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TakenName',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('username');
    }

    #[Test]
    public function discord_registration_accepts_username_not_taken_on_forums(): void
    {
        Notification::fake();

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')
            ->with('AvailableName', 12345)
            ->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')
            ->andReturn((object) ['userid' => 99999]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'AvailableName',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasNoErrors();
    }

    #[Test]
    public function discord_registration_does_not_send_duplicate_notification_on_resubmit(): void
    {
        Notification::fake();

        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('getUserByEmail')
            ->andReturn((object) ['userid' => 99999]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => '2000-01-15',
            'forum_password' => 'password123',
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TestRecruit',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ]);

        Notification::assertNothingSent();
    }

    #[Test]
    public function discord_registration_does_not_create_duplicate_forum_account_on_resubmit(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('getUserByEmail')->andReturn(null);
        $forumServiceMock->shouldNotReceive('createForumAccount');
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => '2000-01-15',
            'forum_password' => 'password123',
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TestRecruit',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ]);
    }

    #[Test]
    public function discord_registration_rejects_username_when_forum_creation_fails(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')->andReturn(null);
        $forumServiceMock->shouldReceive('createForumAccount')->andReturn([
            'success' => false,
            'error'   => "Forum rejected the request (invalid_user_specified). The username 'TestRecruit' may already be taken, or the impersonating user (12345) may be invalid.",
        ]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TestRecruit',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('username');

        $this->assertNotNull($user->fresh()->forum_password);
    }

    #[Test]
    public function discord_registration_keeps_date_of_birth_unset_when_forum_creation_fails_so_a_retry_creates_the_account(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')->andReturn(null);
        $forumServiceMock->shouldReceive('createForumAccount')->once()->andReturn(['success' => false, 'error' => 'HTTP 400: too short']);
        $forumServiceMock->shouldReceive('createForumAccount')->once()->andReturn(['success' => true]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $payload = [
            'username'              => 'TestRecruit',
            'date_of_birth'         => '2000-01-15',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'division_id'           => $division->id,
        ];

        $this->actingAs($user)->post(route('auth.discord.register'), $payload)
            ->assertSessionHasErrors('username');
        $this->assertNull($user->fresh()->date_of_birth);

        $this->actingAs($user->fresh())->post(route('auth.discord.register'), $payload)
            ->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->date_of_birth);
        $this->assertNull($user->fresh()->forum_password);
    }

    #[Test]
    public function discord_registration_clears_forum_password_when_forum_account_created(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')->andReturn(false);
        $forumServiceMock->shouldReceive('getUserByEmail')->andReturn(null);
        $forumServiceMock->shouldReceive('createForumAccount')->andReturn(['success' => true]);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => null,
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TestRecruit',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->forum_password);
    }

    #[Test]
    public function discord_callback_generates_unique_name_when_sanitized_username_is_taken(): void
    {
        User::factory()->create(['name' => 'TakenUser']);

        $this->mockDiscordUser([
            'id'       => '111222333444',
            'nickname' => 'TakenUser',
            'email'    => 'unique@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $user = User::where('discord_id', '111222333444')->first();
        $this->assertNotNull($user);
        $this->assertEquals('TakenUser_1', $user->name);

        $response->assertRedirect(route('auth.discord.pending'));
        $response->assertSessionHasErrors('username');
    }

    #[Test]
    public function discord_callback_chains_unique_name_suffix_when_multiple_collisions_exist(): void
    {
        User::factory()->create(['name' => 'TakenUser']);
        User::factory()->create(['name' => 'TakenUser_1']);

        $this->mockDiscordUser([
            'id'       => '555666777888',
            'nickname' => 'TakenUser',
            'email'    => 'another@discord.com',
        ]);

        $response = $this->get(route('auth.discord.callback'));

        $user = User::where('discord_id', '555666777888')->first();
        $this->assertNotNull($user);
        $this->assertEquals('TakenUser_2', $user->name);

        $response->assertSessionHasErrors('username');
    }

    #[Test]
    public function discord_registration_shows_step_one_when_errors_exist_despite_prior_date_of_birth(): void
    {
        $division = Division::factory()->create(['active' => true]);
        Member::factory()->create([
            'division_id' => $division->id,
            'position'    => Position::COMMANDING_OFFICER,
            'clan_id'     => 12345,
        ]);

        $forumServiceMock = Mockery::mock(AODForumService::class);
        $forumServiceMock->shouldReceive('userExists')
            ->with('TakenName', 12345)
            ->andReturn(true);
        $this->app->instance(AODForumService::class, $forumServiceMock);

        $user = User::factory()->pending()->create([
            'discord_id'     => '123456789',
            'date_of_birth'  => '2000-01-15',
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->post(route('auth.discord.register'), [
                'username'              => 'TakenName',
                'date_of_birth'         => '2000-01-15',
                'password'              => 'password123',
                'password_confirmation' => 'password123',
                'division_id'           => $division->id,
            ])
            ->assertSessionHasErrors('username')
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('auth.discord.pending'))
            ->assertInertia(fn ($page) => $page
                ->component('auth/discord-pending')
                ->where('needsRegistration', true));
    }

    #[Test]
    public function discord_callback_stores_avatar_hash_in_session_for_pending_user(): void
    {
        $this->mockDiscordUser([
            'id'       => '111999222',
            'nickname' => 'AvatarUser',
            'email'    => 'avatar@discord.com',
            'avatar'   => 'abc123hash',
        ]);

        $this->get(route('auth.discord.callback'));

        $this->assertEquals('abc123hash', session('discord_avatar_hash'));
    }

    #[Test]
    public function discord_callback_does_not_store_avatar_when_none_provided(): void
    {
        $this->mockDiscordUser([
            'id'     => '333444555',
            'email'  => 'noavatar@discord.com',
            'avatar' => null,
        ]);

        $this->get(route('auth.discord.callback'));

        $this->assertNull(session('discord_avatar_hash'));
    }

    private function buildApplicationPayload(Division $division): array
    {
        return $division->applicationFields
            ->mapWithKeys(function ($f) {
                $value = $f->type === 'radio'
                    ? ($f->options[0]['label'] ?? 'Yes')
                    : 'Test answer';

                return ["field_{$f->id}" => $value];
            })
            ->put('handle_value', 'TestHandle')
            ->all();
    }

    private function divisionWithCommaOptions(): Division
    {
        $division = Division::factory()->create(['active' => true]);
        $division->applicationFields()->delete();

        $division->applicationFields()->create([
            'type'          => 'radio',
            'label'         => 'How often do you play?',
            'required'      => true,
            'display_order' => 1,
            'options'       => [['label' => 'Yes, daily'], ['label' => 'No']],
        ]);

        $division->applicationFields()->create([
            'type'          => 'checkbox',
            'label'         => 'What do you play?',
            'required'      => true,
            'display_order' => 2,
            'options'       => [['label' => 'PvP, PvE'], ['label' => 'Raids']],
        ]);

        return $division->fresh();
    }

    private function submitApplicationFor(Division $division, array $answers)
    {
        Notification::fake();

        $user = User::factory()->pending()->create(['discord_id' => '987654322', 'forum_password' => null]);

        $fields  = $division->applicationFields->sortBy('display_order')->values();
        $payload = [
            "field_{$fields[0]->id}" => $answers[0],
            "field_{$fields[1]->id}" => $answers[1],
            'handle_value'           => 'TestHandle',
        ];

        $response = $this->actingAs($user)
            ->withSession(['pending_division_id' => $division->id])
            ->post(route('auth.discord.application'), $payload);

        return [$response, $user];
    }

    #[Test]
    public function submit_application_accepts_options_containing_commas(): void
    {
        $division = $this->divisionWithCommaOptions();

        [$response, $user] = $this->submitApplicationFor($division, ['Yes, daily', ['PvP, PvE']]);

        $response->assertSessionHasNoErrors();
        $application = DivisionApplication::where('user_id', $user->id)->first();
        $this->assertNotNull($application);
        $this->assertSame(
            ['Yes, daily', ['PvP, PvE']],
            collect($application->responses)->pluck('value')->values()->all(),
        );
    }

    #[Test]
    public function submit_application_rejects_fragments_of_comma_options(): void
    {
        $division = $this->divisionWithCommaOptions();

        [$response, $user] = $this->submitApplicationFor($division, ['Yes', ['PvP']]);

        $response->assertSessionHasErrors();
        $this->assertNull(DivisionApplication::where('user_id', $user->id)->first());
    }

    #[Test]
    public function submit_application_stores_avatar_from_session_on_application(): void
    {
        $division = Division::factory()->create(['active' => true]);

        $user = User::factory()->pending()->create([
            'discord_id'     => '987654321',
            'date_of_birth'  => '2000-01-15',
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->withSession([
                'pending_division_id' => $division->id,
                'discord_avatar_hash' => 'testhash456',
            ])
            ->post(route('auth.discord.application'), $this->buildApplicationPayload($division));

        $application = DivisionApplication::where('user_id', $user->id)->first();
        $this->assertNotNull($application);
        $this->assertEquals('testhash456', $application->discord_avatar);
    }

    #[Test]
    public function submit_application_clears_avatar_hash_from_session_after_storing(): void
    {
        $division = Division::factory()->create(['active' => true]);

        $user = User::factory()->pending()->create([
            'discord_id'     => '111222333',
            'date_of_birth'  => '2000-01-15',
            'forum_password' => null,
        ]);

        $this->actingAs($user)
            ->withSession([
                'pending_division_id' => $division->id,
                'discord_avatar_hash' => 'clearedHash',
            ])
            ->post(route('auth.discord.application'), $this->buildApplicationPayload($division))
            ->assertSessionMissing('discord_avatar_hash');
    }

    #[Test]
    public function discord_avatar_url_is_constructed_from_application_fields(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id' => '123456789',
        ]);

        $application = DivisionApplication::factory()->create([
            'user_id'        => $user->id,
            'discord_avatar' => 'abc123',
        ]);

        $this->assertEquals(
            'https://cdn.discordapp.com/avatars/123456789/abc123.png?size=64',
            $application->discordAvatarUrl()
        );
    }

    #[Test]
    public function discord_avatar_url_returns_null_when_no_avatar_stored(): void
    {
        $user = User::factory()->pending()->create([
            'discord_id' => '123456789',
        ]);

        $application = DivisionApplication::factory()->create([
            'user_id'        => $user->id,
            'discord_avatar' => null,
        ]);

        $this->assertNull($application->discordAvatarUrl());
    }

    #[Test]
    public function discord_callback_handles_oauth_failure_gracefully(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')
            ->andThrow(new ClientException(
                'Client error',
                new Request('POST', 'https://discord.com/api/oauth2/token'),
                new Response(400, [], '{"message": "400: Bad Request", "code": 0}')
            ));

        Socialite::shouldReceive('driver')
            ->with('discord')
            ->andReturn($provider);

        $response = $this->get(route('auth.discord.callback'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('discord');
    }
}
