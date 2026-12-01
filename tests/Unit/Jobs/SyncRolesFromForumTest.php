<?php

namespace Tests\Unit\Jobs;

use App\Enums\Role;
use App\Jobs\SyncRolesFromForum;
use App\Models\Division;
use App\Models\User;
use App\Services\ForumProcedureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesMembers;

class SyncRolesFromForumTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    private const int OFFICER_GROUP = 177;

    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $this->division = Division::factory()->create(['active' => true, 'officer_role_id' => self::OFFICER_GROUP]);
    }

    private function account(Role $role, ?int $divisionId = null): User
    {
        return $this->createMemberWithUser(['division_id' => $divisionId ?? $this->division->id], ['role' => $role]);
    }

    private function forumGroups(array $groupsByClanId): void
    {
        $forum = Mockery::mock(ForumProcedureService::class);
        $forum->shouldReceive('getUser')->andReturnUsing(function (int $clanId) use ($groupsByClanId) {
            $groups = $groupsByClanId[$clanId] ?? null;

            return $groups === null ? null : (object) [
                'usergroupid'    => $groups[0],
                'membergroupids' => implode(',', array_slice($groups, 1)),
            ];
        });

        $this->app->instance(ForumProcedureService::class, $forum);
    }

    private function syncRoles(): void
    {
        app()->call([new SyncRolesFromForum, 'handle']);
    }

    #[Test]
    public function an_officer_who_lost_their_forum_group_drops_to_member(): void
    {
        $stale   = $this->account(Role::OFFICER);
        $current = $this->account(Role::OFFICER);

        $this->forumGroups([
            $stale->member->clan_id   => [50],
            $current->member->clan_id => [50, self::OFFICER_GROUP],
        ]);

        $this->syncRoles();

        $this->assertSame(Role::MEMBER, $stale->fresh()->role);
        $this->assertSame([50], $stale->member->fresh()->groups);
        $this->assertSame(Role::OFFICER, $current->fresh()->role);
    }

    #[Test]
    public function roles_move_up_as_well_as_down(): void
    {
        $officer = $this->account(Role::OFFICER);
        $senior  = $this->account(Role::SENIOR_LEADER);

        $this->forumGroups([
            $officer->member->clan_id => [50, 52],
            $senior->member->clan_id  => [50, 6],
        ]);

        $this->syncRoles();

        $this->assertSame(Role::SENIOR_LEADER, $officer->fresh()->role);
        $this->assertSame(Role::ADMIN, $senior->fresh()->role);
    }

    #[Test]
    public function accounts_the_forum_cannot_answer_for_are_left_alone(): void
    {
        $unknown = $this->account(Role::OFFICER);

        $this->forumGroups([]);

        $this->syncRoles();

        $this->assertSame(Role::OFFICER, $unknown->fresh()->role);
    }

    #[Test]
    public function plain_members_and_former_members_are_not_checked(): void
    {
        $member = $this->account(Role::MEMBER);
        $former = $this->account(Role::OFFICER, divisionId: 0);

        $this->forumGroups([
            $member->member->clan_id => [50, 6],
            $former->member->clan_id => [50],
        ]);

        $this->syncRoles();

        $this->assertSame(Role::MEMBER, $member->fresh()->role);
        $this->assertSame(Role::OFFICER, $former->fresh()->role);
    }

    #[Test]
    public function nothing_changes_when_most_accounts_would_change(): void
    {
        $accounts = collect(range(1, 12))->map(fn () => $this->account(Role::OFFICER));

        $this->forumGroups($accounts->mapWithKeys(fn (User $user) => [$user->member->clan_id => [50]])->all());
        Log::spy();

        $this->syncRoles();

        $accounts->each(fn (User $user) => $this->assertSame(Role::OFFICER, $user->fresh()->role));
        Log::shouldHaveReceived('warning')->once();
    }
}
