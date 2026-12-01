<?php

namespace Tests\Feature\Controllers;

use App\Enums\ForumGroup;
use App\Enums\Rank;
use App\Enums\Role;
use App\Models\Handle;
use App\Models\Member;
use App\Models\User;
use App\Services\AODForumService;
use App\Services\ForumProcedureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class RecruitingControllerTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function mockForumUserLookup(int $clanId): void
    {
        $forumUser = (object) ['userid' => $clanId, 'username' => 'TestUser'];
        $mock      = Mockery::mock(AODForumService::class);
        $mock->shouldReceive('getUserByEmail')->andReturn($forumUser);
        $this->app->instance(AODForumService::class, $mock);
    }

    protected function mockForumUserLookupFailure(): void
    {
        $mock = Mockery::mock(AODForumService::class);
        $mock->shouldReceive('getUserByEmail')->andReturn(null);
        $this->app->instance(AODForumService::class, $mock);
    }

    protected function mockProcedureService(array $overrides = []): Mockery\MockInterface
    {
        $mock = Mockery::mock(ForumProcedureService::class);
        $mock->shouldReceive('getUser')->byDefault()->andReturn(
            array_key_exists('getUser', $overrides) ? $overrides['getUser'] : null
        );
        $mock->shouldReceive('setDiscordInfo')->byDefault()->andReturn(
            array_key_exists('setDiscordInfo', $overrides) ? $overrides['setDiscordInfo'] : (object) ['rows_matched' => 1, 'rows_affected' => 1]
        );
        $this->app->instance(ForumProcedureService::class, $mock);

        return $mock;
    }

    #[Test]
    public function index_displays_recruit_page()
    {
        $officer = $this->createOfficer();

        $response = $this->actingAs($officer)
            ->get(route('recruiting.initial'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page->component('recruiting/index')->has('divisions'));
    }

    #[Test]
    public function index_requires_authentication()
    {
        $response = $this->get(route('recruiting.initial'));

        $response->assertRedirect('/login');
    }

    #[Test]
    public function member_cannot_access_recruitment()
    {
        $division   = $this->createActiveDivision();
        $user       = $this->createMemberWithUser(['division_id' => $division->id]);
        $user->role = Role::MEMBER;
        $user->save();

        $response = $this->actingAs($user)
            ->get(route('recruiting.initial'));

        $response->assertForbidden();
    }

    #[Test]
    public function form_displays_for_active_division()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();

        $response = $this->actingAs($officer)
            ->get(route('recruiting.form', $division->slug));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('recruiting/form')
            ->where('divisionSlug', $division->slug)
            ->has('units')
            ->has('ranks'));
    }

    #[Test]
    public function form_passes_the_divisions_handle_types()
    {
        $officer = $this->createOfficer();
        $handle  = Handle::create([
            'label'      => 'Steam Profile',
            'regex'      => '/^[0-9]+$/',
            'regex_hint' => 'Steam ID must be numeric.',
        ]);
        $division = $this->createDivisionWithHandles([$handle]);

        $response = $this->actingAs($officer)
            ->get(route('recruiting.form', $division->slug));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('handleTypes', [['id' => $handle->id, 'label' => 'Steam Profile', 'hint' => 'Steam ID must be numeric.', 'tag' => '']]));
    }

    #[Test]
    public function form_passes_no_handle_types_when_the_division_has_none()
    {
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([]);

        $response = $this->actingAs($officer)
            ->get(route('recruiting.form', $division->slug));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('handleTypes', []));
    }

    #[Test]
    public function form_redirects_for_shutdown_division()
    {
        $officer               = $this->createOfficer();
        $division              = $this->createActiveDivision();
        $division->shutdown_at = now()->subDay();
        $division->save();

        $response = $this->actingAs($officer)
            ->get(route('recruiting.form', $division->slug));

        $response->assertRedirect();
    }

    #[Test]
    public function get_division_recruit_data_returns_json()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);
        $this->createSquad($platoon);

        $response = $this->actingAs($officer)
            ->getJson(route('recruiting.divisionData', $division->slug));

        $response->assertOk();
        $response->assertJsonStructure([
            'units',
            'threads',
            'tasks',
            'welcome_area',
            'welcome_pm',
            'use_welcome_thread',
        ]);
    }

    #[Test]
    public function submit_recruitment_creates_member()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);
        $squad    = $this->createSquad($platoon);

        $response = $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 99999,
                'forum_name' => 'TestRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $squad->id,
                'handles'    => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('members', [
            'clan_id'     => 99999,
            'name'        => 'TestRecruit',
            'division_id' => $division->id,
        ]);
    }

    #[Test]
    public function submit_recruitment_creates_transfer_record()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $response = $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 88888,
                'forum_name' => 'TransferTestRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('transfers', [
            'division_id' => $division->id,
        ]);
    }

    #[Test]
    public function submit_recruitment_creates_rank_action()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $response = $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 77777,
                'forum_name' => 'RankTestRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('rank_actions', [
            'rank'          => Rank::RECRUIT->value,
            'justification' => 'New recruit',
        ]);
    }

    #[Test]
    public function submit_recruitment_rejects_concurrent_duplicate_submission()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $lock = Cache::lock('recruit:member:66666', 30);
        $lock->get();

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 66666,
                'forum_name' => 'DuplicateTestRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(409);
        $this->assertDatabaseMissing('members', ['clan_id' => 66666]);

        $lock->release();
    }

    #[Test]
    public function submit_recruitment_rejects_member_already_in_a_division()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $existing = $this->createMember(['division_id' => $division->id]);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => $existing->clan_id,
                'forum_name' => 'HijackAttempt',
                'rank'       => Rank::SERGEANT_MAJOR->value,
                'unit_id'    => $platoon->id,
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('members', [
            'id'          => $existing->id,
            'division_id' => $division->id,
            'rank'        => $existing->rank->value,
        ]);
    }

    #[Test]
    public function submit_recruitment_allows_member_with_no_active_division()
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $exMember = $this->createMember(['division_id' => 0]);

        $response = $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => $exMember->clan_id,
                'forum_name' => 'ReturningMember',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('members', [
            'id'          => $exMember->id,
            'division_id' => $division->id,
        ]);
    }

    #[Test]
    public function submit_recruitment_rejects_platoon_from_another_division()
    {
        $officer       = $this->createOfficer();
        $division      = $this->createActiveDivision();
        $otherDivision = $this->createActiveDivision();
        $otherPlatoon  = $this->createPlatoon($otherDivision);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 55555,
                'forum_name' => 'CrossDivisionRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $otherPlatoon->id,
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('members', ['clan_id' => 55555]);
    }

    #[Test]
    public function get_division_recruit_data_excludes_pending_users_without_dob(): void
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();

        User::factory()->pending()->create([
            'discord_username' => 'PendingUser1',
            'date_of_birth'    => null,
        ]);

        $response = $this->actingAs($officer)
            ->getJson(route('recruiting.divisionData', $division->slug));

        $response->assertOk();
        $response->assertJsonPath('pending_discord', []);
    }

    #[Test]
    public function get_division_recruit_data_includes_pending_users_with_dob(): void
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();

        $pendingUser = User::factory()->pending()->create([
            'discord_username' => 'ReadyUser',
        ]);

        $response = $this->actingAs($officer)
            ->getJson(route('recruiting.divisionData', $division->slug));

        $response->assertOk();
        $response->assertJsonCount(1, 'pending_discord');
        $response->assertJsonPath('pending_discord.0.discord_username', 'ReadyUser');
    }

    #[Test]
    public function the_pending_list_shows_people_who_chose_this_division_or_whose_choice_is_unknown(): void
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $other    = $this->createActiveDivision();

        User::factory()->pending()->create(['discord_username' => 'ChoseThis', 'pending_division_id' => $division->id]);
        User::factory()->pending()->create(['discord_username' => 'ChoseOther', 'pending_division_id' => $other->id]);
        User::factory()->pending()->create(['discord_username' => 'Unknown', 'pending_division_id' => null]);

        $this->actingAs($officer)
            ->getJson(route('recruiting.divisionData', $division->slug))
            ->assertOk()
            ->assertJsonCount(2, 'pending_discord')
            ->assertJsonFragment(['discord_username' => 'ChoseThis', 'application_division' => $division->name])
            ->assertJsonFragment(['discord_username' => 'Unknown', 'application_division' => null])
            ->assertJsonMissing(['discord_username' => 'ChoseOther']);

        $this->actingAs($officer)
            ->getJson(route('recruiting.divisionData', $division->slug) . '?all_pending=1')
            ->assertJsonCount(3, 'pending_discord')
            ->assertJsonFragment(['discord_username' => 'ChoseOther', 'application_division' => $other->name]);
    }

    #[Test]
    public function submit_discord_recruitment_creates_member(): void
    {
        $this->mockForumUserLookup(12345);
        $this->mockProcedureService();

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create();

        $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'DiscordRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('members', [
            'clan_id'     => 12345,
            'name'        => 'DiscordRecruit',
            'division_id' => $division->id,
        ]);

        $pendingUser->refresh();
        $this->assertNotNull($pendingUser->member_id);
    }

    #[Test]
    public function submit_discord_recruitment_rejects_unsafe_forum_name(): void
    {
        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create();

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => '<script>alert(1)</script>',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('forum_name');
        $pendingUser->refresh();
        $this->assertNull($pendingUser->member_id);
    }

    #[Test]
    public function submit_discord_recruitment_rejects_an_ingame_name_that_fails_the_divisions_handle_format(): void
    {
        $handle = Handle::create([
            'label'      => 'Steam',
            'regex'      => '/^[0-9]+$/',
            'regex_hint' => 'Steam ID must be numeric.',
        ]);
        $officer     = $this->createOfficer();
        $division    = $this->createDivisionWithHandles([$handle]);
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create();

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'DiscordRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$handle->id => 'not-numeric'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors("handles.{$handle->id}");
        $response->assertJson(['message' => 'Steam ID must be numeric.']);
        $pendingUser->refresh();
        $this->assertNull($pendingUser->member_id);
    }

    #[Test]
    public function submit_recruitment_rejects_a_blank_ingame_name_when_the_division_requires_a_handle(): void
    {
        $handle   = Handle::create(['label' => 'Steam']);
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([$handle]);
        $platoon  = $this->createPlatoon($division);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 22222,
                'forum_name' => 'NoHandleRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('handles');
        $response->assertJson(['message' => 'A Steam handle is required for this division.']);
        $this->assertDatabaseMissing('members', ['clan_id' => 22222]);
    }

    #[Test]
    public function submit_recruitment_is_blocked_when_the_division_has_no_handle_types(): void
    {
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([]);
        $platoon  = $this->createPlatoon($division);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 23456,
                'forum_name' => 'NoHandleRequiredRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('handles');
        $this->assertDatabaseMissing('members', ['clan_id' => 23456]);
    }

    #[Test]
    public function submit_discord_recruitment_rejects_concurrent_duplicate_submission(): void
    {
        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create();

        $lock = Cache::lock('recruit:pending-discord:' . $pendingUser->id, 30);
        $lock->get();

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'DiscordRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(409);
        $this->assertNull($pendingUser->fresh()->member_id);

        $lock->release();
    }

    #[Test]
    public function submit_discord_recruitment_returns_error_when_forum_account_missing(): void
    {
        $this->mockForumUserLookupFailure();

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create();

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'TakenName',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'No forum account found for this user and no password is available to create one. The user may need to re-register through Discord.');
    }

    #[Test]
    public function submit_discord_recruitment_rejects_invalid_pending_user(): void
    {
        $officer  = $this->createOfficer();
        $division = $this->createActiveDivision();
        $platoon  = $this->createPlatoon($division);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => 99999,
                'forum_name'      => 'TestRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Pending Discord user not found.');
    }

    #[Test]
    public function submit_discord_recruitment_links_user_to_member(): void
    {
        $this->mockForumUserLookup(67890);
        $this->mockProcedureService();

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create([
            'discord_id'       => '123456789',
            'discord_username' => 'TestDiscord',
        ]);

        $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'LinkedRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $pendingUser->refresh();
        $this->assertNotNull($pendingUser->member_id);
        $this->assertFalse($pendingUser->isPendingRegistration());
    }

    #[Test]
    public function submit_discord_recruitment_uses_existing_forum_account(): void
    {
        $this->mockForumUserLookup(54321);
        $this->mockProcedureService();

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create([
            'email' => 'existing@example.com',
        ]);

        $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'NewForumName',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $this->assertDatabaseHas('members', [
            'clan_id'     => 54321,
            'name'        => 'NewForumName',
            'division_id' => $division->id,
        ]);

        $pendingUser->refresh();
        $this->assertNotNull($pendingUser->member_id);
    }

    #[Test]
    public function discord_recruitment_calls_set_discord_info(): void
    {
        $this->mockForumUserLookup(11111);

        $mock = $this->mockProcedureService();
        $mock->shouldReceive('setDiscordInfo')
            ->once()
            ->with(11111, '555666777', 'DiscordUser#0001')
            ->andReturn((object) ['success' => true]);

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create([
            'discord_id'       => '555666777',
            'discord_username' => 'DiscordUser#0001',
        ]);

        $this->actingAs($officer)
            ->post(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'DiscordRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);
    }

    #[Test]
    public function discord_recruitment_aborts_when_forum_account_not_found(): void
    {
        $this->mockForumUserLookup(33333);
        $this->mockProcedureService(['setDiscordInfo' => (object) ['rows_matched' => 0, 'rows_affected' => 0]]);

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create([
            'discord_id' => '111222333',
        ]);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'MissingForumRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
                'handles'         => [$division->handles->first()->id => 'GameHandle'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', 'Forum account not found for this user. Please contact an administrator.');
        $this->assertDatabaseMissing('members', ['name' => 'MissingForumRecruit']);
    }

    #[Test]
    public function discord_recruitment_blocked_by_ineligible_forum_group(): void
    {
        $this->mockForumUserLookup(44444);
        $this->mockProcedureService([
            'getUser' => (object) ['usergroupid' => ForumGroup::BANNED->value],
        ]);

        $officer     = $this->createOfficer();
        $division    = $this->createActiveDivision();
        $platoon     = $this->createPlatoon($division);
        $pendingUser = User::factory()->pending()->create([
            'discord_id' => '444555666',
        ]);

        $response = $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'        => $division->slug,
                'pending_user_id' => $pendingUser->id,
                'forum_name'      => 'BlockedRecruit',
                'rank'            => Rank::RECRUIT->value,
                'unit_id'         => $platoon->id,
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('members', ['name' => 'BlockedRecruit']);
    }

    #[Test]
    public function validate_member_id_returns_not_found_for_unknown_id(): void
    {
        $this->mockProcedureService(['getUser' => null]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 99999));

        $response->assertOk()->assertJson([
            'is_member'         => false,
            'exists_in_tracker' => false,
            'discord_matches'   => [],
        ]);
    }

    #[Test]
    public function validate_member_id_rejects_a_discord_id_without_querying_the_forum(): void
    {
        $this->mockProcedureService()->shouldNotReceive('getUser');

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', '395448095015567360'));

        $response->assertOk()->assertJson([
            'is_member'         => false,
            'exists_in_tracker' => false,
        ]);
    }

    #[Test]
    public function validate_member_id_flags_existing_tracker_member(): void
    {
        $existing = $this->createMember(['clan_id' => 1234]);
        $this->mockProcedureService(['getUser' => (object) [
            'usergroupid' => ForumGroup::REGISTERED_USER->value,
            'username'    => $existing->name,
        ]]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 1234));

        $response->assertOk()->assertJson([
            'is_member'         => true,
            'exists_in_tracker' => true,
            'discord_matches'   => [],
        ]);
    }

    #[Test]
    public function validate_member_id_returns_discord_matches_from_forum_profile(): void
    {
        $existingMember = $this->createMember(['discord_id' => '111222333']);
        $this->mockProcedureService(['getUser' => (object) [
            'usergroupid' => ForumGroup::REGISTERED_USER->value,
            'username'    => 'NewRecruit',
            'discord_id'  => '111222333',
        ]]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 9999));

        $response->assertOk()
            ->assertJson(['discord_matches' => [['clan_id' => $existingMember->clan_id]]])
            ->assertJsonCount(1, 'discord_matches');
    }

    #[Test]
    public function validate_member_id_returns_discord_matches_from_existing_tracker_member(): void
    {
        $existing = $this->createMember(['clan_id' => 5678, 'discord_id' => '999888777']);
        $this->mockProcedureService(['getUser' => (object) [
            'usergroupid' => ForumGroup::REGISTERED_USER->value,
            'username'    => $existing->name,
        ]]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 5678));

        $response->assertOk()->assertJson([
            'exists_in_tracker' => true,
            'discord_matches'   => [],
        ]);
    }

    #[Test]
    public function validate_member_id_excludes_self_from_discord_matches(): void
    {
        $this->createMember(['clan_id' => 7777, 'discord_id' => '777666555']);
        $this->mockProcedureService(['getUser' => (object) [
            'usergroupid' => ForumGroup::REGISTERED_USER->value,
            'username'    => 'SomeMember',
            'discord_id'  => '777666555',
        ]]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 7777));

        $response->assertOk()->assertJson(['discord_matches' => []]);
    }

    #[Test]
    public function validate_member_id_returns_empty_discord_matches_when_no_discord_id(): void
    {
        $this->mockProcedureService(['getUser' => (object) [
            'usergroupid' => ForumGroup::REGISTERED_USER->value,
            'username'    => 'NewUser',
        ]]);

        $officer  = $this->createOfficer();
        $response = $this->actingAs($officer)->post(route('validate-id', 8888));

        $response->assertOk()->assertJson(['discord_matches' => []]);
    }

    #[Test]
    public function plain_member_cannot_validate_member_id(): void
    {
        $division = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id], ['role' => Role::MEMBER]);

        $this->actingAs($user)
            ->post(route('validate-id', 12345))
            ->assertForbidden();
    }

    #[Test]
    public function plain_member_cannot_validate_member_name(): void
    {
        $division = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id], ['role' => Role::MEMBER]);

        $this->actingAs($user)
            ->postJson(route('validate-name'), ['name' => 'SomeForumName'])
            ->assertForbidden();
    }

    #[Test]
    public function officer_can_validate_member_name(): void
    {
        $officer = $this->createOfficer();

        $this->actingAs($officer)
            ->postJson(route('validate-name'), ['name' => 'SomeForumName'])
            ->assertOk();
    }

    #[Test]
    public function submit_recruitment_accepts_one_of_several_division_handles(): void
    {
        $na       = Handle::create(['label' => 'Warships NA']);
        $eu       = Handle::create(['label' => 'Warships EU']);
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([$na, $eu]);
        $platoon  = $this->createPlatoon($division);

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 31313,
                'forum_name' => 'EuRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$na->id => '', $eu->id => 'EuCaptain'],
            ])
            ->assertSuccessful();

        $member = Member::where('clan_id', 31313)->firstOrFail();
        $this->assertDatabaseHas('handle_member', ['member_id' => $member->id, 'handle_id' => $eu->id, 'value' => 'EuCaptain']);
        $this->assertDatabaseMissing('handle_member', ['member_id' => $member->id, 'handle_id' => $na->id]);
    }

    #[Test]
    public function submit_recruitment_stores_every_filled_division_handle(): void
    {
        $na       = Handle::create(['label' => 'Warships NA']);
        $eu       = Handle::create(['label' => 'Warships EU']);
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([$na, $eu]);
        $platoon  = $this->createPlatoon($division);

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 32323,
                'forum_name' => 'BothRecruit',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$na->id => 'NaCaptain', $eu->id => 'EuCaptain'],
            ])
            ->assertSuccessful();

        $member = Member::where('clan_id', 32323)->firstOrFail();
        $this->assertSame(2, $member->handles()->count());
    }

    #[Test]
    public function submit_recruitment_requires_at_least_one_of_several_division_handles(): void
    {
        $na       = Handle::create(['label' => 'Warships NA']);
        $eu       = Handle::create(['label' => 'Warships EU']);
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([$na, $eu]);
        $platoon  = $this->createPlatoon($division);

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 33333,
                'forum_name' => 'NoHandles',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$na->id => '', $eu->id => ''],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('handles')
            ->assertJson(['message' => 'Enter at least one handle: Warships NA, Warships EU.']);

        $this->assertDatabaseMissing('members', ['clan_id' => 33333]);
    }

    #[Test]
    public function submit_recruitment_validates_each_filled_handle_against_its_own_format(): void
    {
        $na = Handle::create(['label' => 'Warships NA']);
        $eu = Handle::create([
            'label'      => 'Warships EU',
            'regex'      => '/^[a-z]+$/',
            'regex_hint' => 'EU names are lowercase letters.',
        ]);
        $officer  = $this->createOfficer();
        $division = $this->createDivisionWithHandles([$na, $eu]);
        $platoon  = $this->createPlatoon($division);

        $this->actingAs($officer)
            ->postJson(route('recruiting.addMember'), [
                'division'   => $division->slug,
                'member_id'  => 34343,
                'forum_name' => 'BadEu',
                'rank'       => Rank::RECRUIT->value,
                'unit_id'    => $platoon->id,
                'handles'    => [$na->id => 'NaCaptain', $eu->id => 'NOT-VALID'],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors("handles.{$eu->id}")
            ->assertJson(['message' => 'EU names are lowercase letters.']);

        $this->assertDatabaseMissing('members', ['clan_id' => 34343]);
    }
}
