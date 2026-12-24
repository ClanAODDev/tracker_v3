<?php

namespace Tests\Feature\Controllers;

use App\Models\Member;
use App\Models\User;
use App\Notifications\Channel\NotifyAdminDuplicateEmailLogin;
use App\Services\AODForumService;
use App\Services\ForumProcedureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ForumLoginTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function login_form_renders_the_inertia_page(): void
    {
        User::factory()->create();

        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/login')
                ->has('discordEnabled')
                ->where('expired', false));
    }

    #[Test]
    public function login_form_flags_an_expired_session(): void
    {
        User::factory()->create();

        $this->get('/login?expired=1')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('auth/login')
                ->where('expired', true));
    }

    #[Test]
    public function failed_login_returns_validation_errors(): void
    {
        User::factory()->create();

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($u) => $u);
            $mock->shouldReceive('authenticate')->andReturn(null);
        });

        $this->from('/login')
            ->post('/login', ['username' => 'nobody', 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    #[Test]
    public function repeated_failed_logins_are_locked_out(): void
    {
        User::factory()->create();

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($u) => $u);
            $mock->shouldReceive('authenticate')->andReturn(null);
        });

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'spammer', 'password' => 'wrong']);
        }

        $this->from('/login')
            ->post('/login', ['username' => 'spammer', 'password' => 'wrong'])
            ->assertStatus(302)
            ->assertSessionHasErrors('username');

        $this->assertStringContainsString(
            'Too many login attempts',
            session('errors')->first('username'),
        );
    }

    #[Test]
    public function login_uses_clan_id_not_name_to_find_member(): void
    {
        $member1 = Member::factory()->create([
            'clan_id' => 11111,
            'name'    => 'DuplicateName',
        ]);
        $member2 = Member::factory()->create([
            'clan_id' => 22222,
            'name'    => 'DuplicateName',
        ]);

        $user1 = User::factory()->create(['member_id' => $member1->id]);
        $user2 = User::factory()->create(['member_id' => $member2->id]);

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($u) => $u);
            $mock->shouldReceive('authenticate')->andReturn([
                'clan_id' => 22222,
                'email'   => 'test@example.com',
                'roles'   => [2],
            ]);
        });

        $this->post('/login', [
            'username' => 'DuplicateName',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user2);
    }

    #[Test]
    public function forum_login_remembers_the_user(): void
    {
        $member = Member::factory()->create(['clan_id' => 33333]);
        $user   = User::factory()->create(['member_id' => $member->id]);

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturnUsing(fn ($u) => $u);
            $mock->shouldReceive('authenticate')->andReturn(['clan_id' => 33333, 'email' => 'test@example.com', 'roles' => [2]]);
        });

        $this->post('/login', ['username' => 'someone', 'password' => 'password'])
            ->assertCookie(auth()->guard()->getRecallerName());

        $this->assertNotNull($user->fresh()->remember_token);
    }

    #[Test]
    public function login_accepts_a_forum_email_and_resolves_the_username(): void
    {
        $member = Member::factory()->create(['clan_id' => 55555]);
        $user   = User::factory()->create(['member_id' => $member->id]);

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')
                ->with('Player@Example.com', '127.0.0.1')
                ->andReturn('PlayerOne');
            $mock->shouldReceive('authenticate')
                ->with('PlayerOne', 'password')
                ->andReturn(['clan_id' => 55555, 'email' => 'player@example.com', 'roles' => [2]]);
        });

        $this->post('/login', ['username' => 'Player@Example.com', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function login_rejects_an_email_matching_multiple_forum_accounts(): void
    {
        User::factory()->create();

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')->andReturn(null);
            $mock->shouldNotReceive('authenticate');
        });

        $this->from('/login')
            ->post('/login', ['username' => 'shared@example.com', 'password' => 'password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    #[Test]
    public function a_forum_session_cookie_does_not_log_a_guest_back_in(): void
    {
        $member = Member::factory()->create(['clan_id' => 44444]);
        User::factory()->create(['member_id' => $member->id]);

        $this->mock(ForumProcedureService::class)->shouldNotReceive('checkSession');

        $this->withCookie('aod_sessionhash', 'valid_hash')
            ->get('/login')
            ->assertOk();

        $this->assertGuest();
    }

    #[Test]
    public function duplicate_email_login_alerts_the_msgt_channel_once_per_hour(): void
    {
        config(['aod.msgt-channel' => '987654321']);
        Notification::fake();
        User::factory()->create();

        $this->mockForumEmailLookup([
            (object) ['username' => 'FirstAccount'],
            (object) ['username' => 'SecondAccount'],
        ]);

        for ($i = 0; $i < 2; $i++) {
            $this->from('/login')
                ->post('/login', ['username' => 'shared@example.com', 'password' => 'password'])
                ->assertSessionHasErrors('username');
        }

        $this->assertGuest();

        Notification::assertSentOnDemandTimes(NotifyAdminDuplicateEmailLogin::class, 1);
        Notification::assertSentOnDemand(
            NotifyAdminDuplicateEmailLogin::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['admin'] === '987654321'
        );
    }

    #[Test]
    public function duplicate_email_alert_does_not_include_the_raw_email(): void
    {
        config(['aod.msgt-channel' => '987654321']);
        Notification::fake();
        User::factory()->create();

        $this->mockForumEmailLookup([
            (object) ['username' => 'FirstAccount'],
            (object) ['username' => 'SecondAccount'],
        ]);

        $this->post('/login', ['username' => 'shared@example.com', 'password' => 'password']);

        Notification::assertSentOnDemand(
            NotifyAdminDuplicateEmailLogin::class,
            fn ($notification) => $notification->usernames === ['FirstAccount', 'SecondAccount']
                && ! str_contains(json_encode($notification->usernames), 'shared@example.com')
        );
    }

    #[Test]
    public function a_username_and_its_email_share_one_login_throttle(): void
    {
        User::factory()->create();

        $this->mock(AODForumService::class, function ($mock) {
            $mock->shouldReceive('resolveLoginUsername')
                ->andReturnUsing(fn ($identifier) => $identifier === 'jane@example.com' ? 'Jane' : $identifier);
            $mock->shouldReceive('authenticate')->andReturn(null);
        });

        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', ['username' => 'Jane', 'password' => 'wrong']);
        }

        for ($i = 0; $i < 2; $i++) {
            $this->post('/login', ['username' => 'jane@example.com', 'password' => 'wrong']);
        }

        $this->from('/login')
            ->post('/login', ['username' => 'Jane', 'password' => 'wrong'])
            ->assertSessionHasErrors('username');

        $this->assertStringContainsString('Too many login attempts', session('errors')->first('username'));
    }

    #[Test]
    public function a_plain_username_is_passed_through_untrimmed(): void
    {
        DB::shouldReceive('connection')->never();

        $this->assertSame(' Jane ', app(AODForumService::class)->resolveLoginUsername(' Jane '));
    }

    #[Test]
    public function an_email_is_trimmed_before_it_is_looked_up(): void
    {
        $this->mockForumEmailLookup([(object) ['username' => 'Jane']]);

        $this->assertSame('Jane', app(AODForumService::class)->resolveLoginUsername('  jane@example.com '));
    }

    #[Test]
    public function email_lookups_share_one_query_returning_every_row_or_the_first(): void
    {
        $rows = [(object) ['username' => 'First'], (object) ['username' => 'Second']];
        $this->mockForumEmailLookup($rows);

        $service = app(AODForumService::class);

        $this->assertSame($rows, $service->getUsersByEmail('shared@example.com'));
        $this->assertSame($rows[0], $service->getUserByEmail('shared@example.com'));
    }

    private function mockForumEmailLookup(array $rows): void
    {
        $connection = Mockery::mock();
        $connection->shouldReceive('select')->andReturn($rows);

        DB::shouldReceive('connection')->with('aod_forums')->andReturn($connection);
    }
}
