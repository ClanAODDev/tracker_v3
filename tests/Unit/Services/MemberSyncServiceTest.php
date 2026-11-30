<?php

namespace Tests\Unit\Services;

use App\AOD\MemberSync\GetDivisionInfo;
use App\Enums\Position;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberRequest;
use App\Models\Unit;
use App\Notifications\Channel\NotifyDivisionMemberRemoved;
use App\Notifications\Channel\NotifyDivisionMissingForumDivision;
use App\Services\MemberSyncService;
use App\Services\Units\UnitAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MemberSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sync_returns_false_when_no_data(): void
    {
        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = null;

        $service = new MemberSyncService($mockInfo);

        $this->assertFalse($service->sync());
    }

    #[Test]
    public function sync_returns_true_with_valid_data(): void
    {
        $division = Division::factory()->create();

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 12345,
                'username'            => 'AOD_TestUser',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'testuser#1234',
                'discordid'           => '123456789',
                'postcount'           => 10,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'abc123',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $service = new MemberSyncService($mockInfo);

        $this->assertTrue($service->sync());
    }

    #[Test]
    public function sync_creates_new_members(): void
    {
        $division = Division::factory()->create();

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 99999,
                'username'            => 'AOD_NewMember',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'newmember#1234',
                'discordid'           => '999999999',
                'postcount'           => 5,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'xyz789',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertDatabaseHas('members', [
            'clan_id' => 99999,
            'name'    => 'NewMember',
        ]);

        $stats = $service->getStats();
        $this->assertEquals(1, $stats['added']);
    }

    #[Test]
    public function sync_updates_existing_members(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55555,
            'name'        => 'OldName',
            'division_id' => $division->id,
            'posts'       => 10,
        ]);

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 55555,
                'username'            => 'AOD_NewName',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'user#1234',
                'discordid'           => '555555555',
                'postcount'           => 20,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'abc123',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $member->refresh();
        $this->assertEquals('NewName', $member->name);
        $this->assertEquals(20, $member->posts);

        $stats = $service->getStats();
        $this->assertEquals(1, $stats['updated']);
    }

    #[Test]
    public function sync_takes_the_join_date_from_the_forum(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55556,
            'division_id' => $division->id,
            'join_date'   => '2026-03-01',
        ]);

        $service = new MemberSyncService($this->forumInfoFor($member, $division, '2016-05-12'));
        $service->sync();

        $this->assertSame('2016-05-12', $member->fresh()->join_date->toDateString());
    }

    #[Test]
    public function sync_keeps_the_join_date_when_the_forum_has_none(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55557,
            'division_id' => $division->id,
            'join_date'   => '2019-03-01',
        ]);

        $service = new MemberSyncService($this->forumInfoFor($member, $division, '1970-01-01'));
        $service->sync();

        $this->assertSame('2019-03-01', $member->fresh()->join_date->toDateString());
    }

    #[Test]
    public function sync_reads_the_epoch_join_date_the_forum_actually_sends(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55558,
            'name'        => 'EpochMember',
            'division_id' => $division->id,
            'join_date'   => '2026-03-01',
            'posts'       => 10,
        ]);

        $service = new MemberSyncService($this->forumInfoFor($member, $division, '1473639000'));
        $service->sync();

        $this->assertSame('2016-09-11', $member->fresh()->join_date->toDateString());
        $this->assertSame(0, $service->getStats()['errors']);
    }

    #[Test]
    public function sync_still_updates_other_fields_when_the_join_date_is_unusable(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55559,
            'division_id' => $division->id,
            'join_date'   => '2019-03-01',
            'posts'       => 10,
        ]);

        foreach (['0', 'not-a-date', ''] as $bad) {
            $info                       = $this->forumInfoFor($member, $division, $bad);
            $info->data[0]['postcount'] = 99;

            (new MemberSyncService($info))->sync();

            $this->assertSame('2019-03-01', $member->fresh()->join_date->toDateString());
            $this->assertSame(99, $member->fresh()->posts);

            $member->update(['posts' => 10]);
        }
    }

    private function forumInfoFor(Member $member, Division $division, string $joinDate): GetDivisionInfo
    {
        $info       = Mockery::mock(GetDivisionInfo::class);
        $info->data = [
            [
                'userid'              => $member->clan_id,
                'username'            => 'AOD_' . $member->name,
                'joindate'            => $joinDate,
                'aoddivision'         => $division->name,
                'aodrankval'          => $member->rank->value + 2,
                'discordtag'          => $member->discord,
                'discordid'           => (string) $member->discord_id,
                'postcount'           => $member->posts,
                'allow_pm'            => $member->allow_pm,
                'allow_export'        => 'yes',
                'tsid'                => 'abc123',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        return $info;
    }

    #[Test]
    public function callbacks_are_invoked(): void
    {
        $division = Division::factory()->create();

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 77777,
                'username'            => 'AOD_CallbackTest',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'callback#1234',
                'discordid'           => '777777777',
                'postcount'           => 5,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'def456',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $addedMembers = [];

        $service = new MemberSyncService($mockInfo);
        $service->onAdd(function ($name, $id) use (&$addedMembers) {
            $addedMembers[] = ['name' => $name, 'id' => $id];
        });

        $service->sync();

        $this->assertCount(1, $addedMembers);
        $this->assertEquals('AOD_CallbackTest', $addedMembers[0]['name']);
    }

    #[Test]
    public function get_stats_returns_sync_statistics(): void
    {
        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [];

        $service = new MemberSyncService($mockInfo);

        $stats = $service->getStats();

        $this->assertArrayHasKey('added', $stats);
        $this->assertArrayHasKey('updated', $stats);
        $this->assertArrayHasKey('removed', $stats);
        $this->assertArrayHasKey('errors', $stats);
    }

    #[Test]
    public function skips_members_with_none_division(): void
    {
        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 88888,
                'username'            => 'AOD_NoDivision',
                'joindate'            => '2024-01-01',
                'aoddivision'         => 'None',
                'aodrankval'          => 3,
                'discordtag'          => 'none#1234',
                'discordid'           => '888888888',
                'postcount'           => 5,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'ghi789',
                'lastdiscord_status'  => 'disconnected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertDatabaseMissing('members', [
            'clan_id' => 88888,
        ]);
    }

    #[Test]
    public function members_with_pending_requests_are_not_removed(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 22222,
            'division_id' => $division->id,
        ]);

        MemberRequest::factory()->create([
            'member_id'      => $member->id,
            'requester_id'   => $member->id,
            'division_id'    => $division->id,
            'approved_at'    => null,
            'hold_placed_at' => null,
        ]);

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertDatabaseHas('members', ['clan_id' => 22222, 'division_id' => $division->id]);
        $this->assertEquals(0, $service->getStats()['removed']);
    }

    #[Test]
    public function members_with_on_hold_requests_are_not_removed(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 33333,
            'division_id' => $division->id,
        ]);

        MemberRequest::factory()->create([
            'member_id'      => $member->id,
            'requester_id'   => $member->id,
            'division_id'    => $division->id,
            'approved_at'    => null,
            'hold_placed_at' => now(),
        ]);

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertDatabaseHas('members', ['clan_id' => 33333, 'division_id' => $division->id]);
        $this->assertEquals(0, $service->getStats()['removed']);
    }

    #[Test]
    public function recently_approved_members_are_not_removed_while_awaiting_the_forum(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55555,
            'division_id' => $division->id,
        ]);

        MemberRequest::factory()->create([
            'member_id'    => $member->id,
            'requester_id' => $member->id,
            'division_id'  => $division->id,
            'approved_at'  => now()->subHours(23),
        ]);

        $service = new MemberSyncService($this->forumInfo(99993, $division->name));
        $service->sync();

        $this->assertDatabaseHas('members', ['clan_id' => 55555, 'division_id' => $division->id]);
        $this->assertEquals(0, $service->getStats()['removed']);
    }

    #[Test]
    public function recently_approved_members_still_take_forum_updates(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 55556,
            'name'        => 'OldName',
            'division_id' => $division->id,
        ]);

        MemberRequest::factory()->create([
            'member_id'    => $member->id,
            'requester_id' => $member->id,
            'division_id'  => $division->id,
            'approved_at'  => now()->subHour(),
        ]);

        (new MemberSyncService($this->forumInfo(55556, $division->name)))->sync();

        $this->assertSame('Mover55556', $member->fresh()->name);
    }

    #[Test]
    public function members_approved_past_the_grace_window_are_removed_when_absent_from_forum(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'     => 44444,
            'division_id' => $division->id,
        ]);

        MemberRequest::factory()->create([
            'member_id'    => $member->id,
            'requester_id' => $member->id,
            'division_id'  => $division->id,
            'approved_at'  => now()->subHours(25),
        ]);

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 99991,
                'username'            => 'AOD_OtherMember',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'other#1234',
                'discordid'           => '999910000',
                'postcount'           => 5,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'abc000',
                'lastdiscord_status'  => 'connected',
                'lastactivity'        => time(),
                'lastdiscord_connect' => time(),
            ],
        ];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertEquals(1, $service->getStats()['removed']);
    }

    #[Test]
    public function forum_removal_notice_names_the_members_unit(): void
    {
        Notification::fake();

        $division = Division::factory()->create();
        $division->settings()->set('chat_alerts.member_removed', 'officers');
        $platoon = Unit::factory()->create(['division_id' => $division->id, 'name' => 'Alpha Company']);
        $squad   = Unit::factory()->childOf($platoon)->create(['name' => 'Red Squad']);
        $member  = Member::factory()->create(['clan_id' => 44445, 'division_id' => $division->id, 'unit_id' => $squad->id]);
        MemberRequest::factory()->create([
            'member_id'    => $member->id,
            'requester_id' => $member->id,
            'division_id'  => $division->id,
            'approved_at'  => now()->subHours(25),
        ]);

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [[
            'userid'       => 99992, 'username' => 'AOD_Other', 'joindate' => '2024-01-01', 'aoddivision' => $division->name,
            'aodrankval'   => 3, 'discordtag' => 'o#1', 'discordid' => '999920000', 'postcount' => 5, 'allow_pm' => 1,
            'allow_export' => 'yes', 'tsid' => 'x', 'lastdiscord_status' => 'connected', 'lastactivity' => time(), 'lastdiscord_connect' => time(),
        ]];

        (new MemberSyncService($mockInfo))->sync();

        Notification::assertSentTo($division, NotifyDivisionMemberRemoved::class, function (NotifyDivisionMemberRemoved $notification) use ($division) {
            $fields = $notification->toBot($division)['body']['embeds'][0]['fields'];

            return collect($fields)->firstWhere('name', 'Unit')['value'] === 'Alpha Company / Red Squad';
        });
    }

    #[Test]
    public function handles_zero_date_values(): void
    {
        $division = Division::factory()->create();

        $mockInfo       = Mockery::mock(GetDivisionInfo::class);
        $mockInfo->data = [
            [
                'userid'              => 11111,
                'username'            => 'AOD_ZeroDate',
                'joindate'            => '2024-01-01',
                'aoddivision'         => $division->name,
                'aodrankval'          => 3,
                'discordtag'          => 'zerodate#1234',
                'discordid'           => '111111111',
                'postcount'           => 5,
                'allow_pm'            => 1,
                'allow_export'        => 'yes',
                'tsid'                => 'zero123',
                'lastdiscord_status'  => 'never_configured',
                'lastactivity'        => '0000-00-00 00:00:00',
                'lastdiscord_connect' => '0000-00-00 00:00:00',
            ],
        ];

        $service = new MemberSyncService($mockInfo);
        $service->sync();

        $this->assertDatabaseHas('members', [
            'clan_id'             => 11111,
            'name'                => 'ZeroDate',
            'last_activity'       => null,
            'last_voice_activity' => null,
        ]);
    }

    #[Test]
    public function members_the_forum_lists_in_no_division_are_flagged_until_it_lists_one_again(): void
    {
        $division = Division::factory()->create();
        $member   = Member::factory()->create([
            'clan_id'             => 77777,
            'division_id'         => $division->id,
            'last_voice_activity' => now()->subDays(10),
        ]);

        Log::spy();
        Notification::fake();
        $service = new MemberSyncService($this->forumInfo(77777, 'None'));
        $service->sync();

        Notification::assertSentTo($division, NotifyDivisionMissingForumDivision::class);
        Notification::assertSentTimes(NotifyDivisionMissingForumDivision::class, 1);

        $member->refresh();
        $this->assertNotNull($member->forum_division_missing_since);
        $this->assertSame($division->id, $member->division_id);
        $this->assertTrue($member->last_voice_activity->lt(now()->subDays(9)));
        $this->assertSame(1, $service->getStats()['missingForumDivision']);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context) => $context === ['count' => 1])->once();

        $flaggedAt = $member->forum_division_missing_since;
        $this->travel(2)->hours();
        (new MemberSyncService($this->forumInfo(77777, 'None')))->sync();
        $this->assertTrue($flaggedAt->equalTo($member->fresh()->forum_division_missing_since));
        Notification::assertSentTimes(NotifyDivisionMissingForumDivision::class, 1);

        (new MemberSyncService($this->forumInfo(77777, $division->name)))->sync();

        $member->refresh();
        $this->assertNull($member->forum_division_missing_since);
        $this->assertTrue($member->last_voice_activity->gt(now()->subDay()));
    }

    #[Test]
    public function html_escaped_forum_division_names_still_match(): void
    {
        $division = Division::factory()->create(['name' => 'War & Soul']);
        $member   = Member::factory()->create([
            'clan_id'             => 77778,
            'division_id'         => $division->id,
            'last_voice_activity' => now()->subDays(10),
        ]);

        $service = new MemberSyncService($this->forumInfo(77778, 'War &amp; Soul'));
        $service->sync();

        $member->refresh();
        $this->assertSame($division->id, $member->division_id);
        $this->assertTrue($member->last_voice_activity->gt(now()->subDay()));
        $this->assertSame(0, $service->getStats()['errors']);
    }

    #[Test]
    public function a_forum_division_change_resets_platoon_and_squad(): void
    {
        [$from, $to] = [Division::factory()->create(), Division::factory()->create()];
        $platoon     = Unit::factory()->create(['division_id' => $from->id]);
        $squad       = Unit::factory()->childOf($platoon)->create();
        $member      = Member::factory()->create([
            'clan_id'     => 66666,
            'division_id' => $from->id,
            'unit_id'     => $squad->id,
            'position'    => Position::MEMBER,
        ]);

        (new MemberSyncService($this->forumInfo(66666, $to->name)))->sync();

        $member->refresh();
        $this->assertSame($to->id, $member->division_id);
        $this->assertNull($member->unit_id);
    }

    #[Test]
    public function a_forum_division_change_vacates_the_platoon_the_member_led(): void
    {
        [$from, $to] = [Division::factory()->create(), Division::factory()->create()];
        $platoon     = Unit::factory()->create(['division_id' => $from->id]);
        $member      = Member::factory()->create([
            'clan_id'     => 77777,
            'division_id' => $from->id,
            'unit_id'     => $platoon->id,
            'position'    => Position::PLATOON_LEADER,
        ]);
        $units = app(UnitAssignment::class);
        $units->setLeader($platoon, $member->id);

        (new MemberSyncService($this->forumInfo(77777, $to->name)))->sync();

        $this->assertSame(Position::MEMBER, $member->fresh()->position);
        $this->assertNull($platoon->fresh()->leader_member_id);
    }

    #[Test]
    public function a_sync_without_a_division_change_keeps_platoon_and_squad(): void
    {
        $division = Division::factory()->create();
        $platoon  = Unit::factory()->create(['division_id' => $division->id]);
        $squad    = Unit::factory()->childOf($platoon)->create();
        $member   = Member::factory()->create([
            'clan_id'     => 88888,
            'division_id' => $division->id,
            'unit_id'     => $squad->id,
            'posts'       => 1,
        ]);

        (new MemberSyncService($this->forumInfo(88888, $division->name)))->sync();

        $member->refresh();
        $this->assertSame($squad->id, $member->unit_id);
    }

    private function forumInfo(int $userId, string $divisionName): GetDivisionInfo
    {
        $info       = Mockery::mock(GetDivisionInfo::class);
        $info->data = [[
            'userid'              => $userId,
            'username'            => 'AOD_Mover' . $userId,
            'joindate'            => '2024-01-01',
            'aoddivision'         => $divisionName,
            'aodrankval'          => 3,
            'discordtag'          => 'mover',
            'discordid'           => (string) $userId,
            'postcount'           => 50,
            'allow_pm'            => 1,
            'allow_export'        => 'yes',
            'tsid'                => '',
            'lastdiscord_status'  => 'connected',
            'lastactivity'        => time(),
            'lastdiscord_connect' => time(),
        ]];

        return $info;
    }
}
