<?php

namespace Tests\Feature\Filament;

use App\Enums\Ability;
use App\Enums\Position;
use App\Filament\Mod\Resources\MemberAwardResource;
use App\Filament\Mod\Resources\MemberAwardResource\Pages\CreateMemberAward;
use App\Filament\Mod\Resources\MemberAwardResource\Pages\EditMemberAward;
use App\Models\Award;
use App\Models\MemberAward;
use App\Models\UserAbility;
use App\Notifications\Channel\NotifyDivisionMemberAwardsBulk;
use App\Notifications\DM\NotifyMemberAwardReceived;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class MemberAwardResourceScopeTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('mod');
    }

    #[Test]
    public function division_leader_cannot_grant_an_award_from_another_division(): void
    {
        $division      = $this->createActiveDivision();
        $otherDivision = $this->createActiveDivision();
        $leader        = $this->createSeniorLeader($division);
        $award         = Award::factory()->create(['division_id' => $otherDivision->id]);
        $recipient     = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm([
                'award_id'  => $award->id,
                'member_id' => $recipient->id,
                'reason'    => 'Great work',
                'approved'  => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['award_id']);

        $this->assertDatabaseMissing('award_member', ['award_id' => $award->id]);
    }

    #[Test]
    public function division_leader_can_grant_an_award_from_their_own_division_and_reach_the_edit_page(): void
    {
        $division  = $this->createActiveDivision();
        $leader    = $this->createSeniorLeader($division);
        $award     = Award::factory()->create(['division_id' => $division->id]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm([
                'award_id'  => $award->id,
                'member_id' => $recipient->id,
                'reason'    => 'Great work',
                'approved'  => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $memberAward = MemberAward::where('award_id', $award->id)->firstOrFail();

        Livewire::test(EditMemberAward::class, ['record' => $memberAward->getRouteKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function admin_cannot_grant_a_division_specific_award_here(): void
    {
        $division  = $this->createActiveDivision();
        $admin     = $this->createAdmin();
        $award     = Award::factory()->create(['division_id' => $division->id]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($admin);

        Livewire::test(CreateMemberAward::class)
            ->fillForm([
                'award_id'  => $award->id,
                'member_id' => $recipient->id,
                'reason'    => 'Great work',
                'approved'  => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['award_id']);
    }

    #[Test]
    public function senior_leader_division_leader_can_request_a_clan_wide_award_and_reach_the_edit_page(): void
    {
        $division  = $this->createActiveDivision();
        $leader    = $this->createSeniorLeader($division);
        $award     = Award::factory()->create(['division_id' => null]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm([
                'division_filter' => 'clan-wide',
                'award_id'        => $award->id,
                'member_id'       => $recipient->id,
                'reason'          => 'Five years of service',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $memberAward = MemberAward::where('award_id', $award->id)->firstOrFail();

        $this->assertFalse((bool) $memberAward->approved);

        Livewire::test(EditMemberAward::class, ['record' => $memberAward->getRouteKey()])
            ->assertSuccessful();
    }

    #[Test]
    public function senior_leader_division_leader_still_cannot_use_another_divisions_award(): void
    {
        $division      = $this->createActiveDivision();
        $otherDivision = $this->createActiveDivision();
        $leader        = $this->createSeniorLeader($division);
        $award         = Award::factory()->create(['division_id' => $otherDivision->id]);
        $recipient     = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm(['award_id' => $award->id, 'member_id' => $recipient->id, 'reason' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['award_id']);
    }

    #[Test]
    public function officer_division_leader_cannot_request_a_clan_wide_award(): void
    {
        $division = $this->createActiveDivision();
        $leader   = $this->createOfficer($division);
        $leader->member->update(['position' => Position::COMMANDING_OFFICER]);
        $award     = Award::factory()->create(['division_id' => null]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm(['award_id' => $award->id, 'member_id' => $recipient->id, 'reason' => 'x'])
            ->call('create')
            ->assertHasFormErrors(['award_id']);
    }

    #[Test]
    public function an_officer_division_leader_granted_clan_wide_awards_can_request_one(): void
    {
        $division = $this->createActiveDivision();
        $leader   = $this->createOfficer($division);
        $leader->member->update(['position' => Position::COMMANDING_OFFICER]);
        UserAbility::create(['user_id' => $leader->id, 'ability' => Ability::GrantClanWideAwards->value, 'reason' => 'test']);
        $award     = Award::factory()->create(['division_id' => null]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm(['division_filter' => 'clan-wide', 'award_id' => $award->id, 'member_id' => $recipient->id, 'reason' => 'x'])
            ->call('create')
            ->assertHasNoFormErrors(['award_id']);

        $this->assertTrue(MemberAward::where('award_id', $award->id)->where('member_id', $recipient->id)->exists());
    }

    #[Test]
    public function an_admin_who_is_also_the_division_leader_sees_division_and_clan_wide_awards(): void
    {
        $division      = $this->createActiveDivision();
        $otherDivision = $this->createActiveDivision();
        $leader        = $this->createAdmin(['division_id' => $division->id, 'position' => Position::COMMANDING_OFFICER]);

        $divisionAward = MemberAward::factory()->create(['approved' => false, 'award_id' => Award::factory()->create(['division_id' => $division->id])->id]);
        $clanWide      = MemberAward::factory()->create(['approved' => false, 'award_id' => Award::factory()->create(['division_id' => null])->id]);
        $otherAward    = MemberAward::factory()->create(['approved' => false, 'award_id' => Award::factory()->create(['division_id' => $otherDivision->id])->id]);

        $this->actingAs($leader);

        $visible = MemberAwardResource::getEloquentQuery()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$divisionAward->id, $clanWide->id], $visible);
        $this->assertNotContains($otherAward->id, $visible);
    }

    #[Test]
    public function an_admin_who_leads_a_division_can_request_an_award_for_that_division(): void
    {
        $division  = $this->createActiveDivision();
        $leader    = $this->createAdmin(['division_id' => $division->id, 'position' => Position::COMMANDING_OFFICER]);
        $award     = Award::factory()->create(['division_id' => $division->id]);
        $recipient = $this->createMember(['division_id' => $division->id]);

        $this->actingAs($leader);

        Livewire::test(CreateMemberAward::class)
            ->fillForm([
                'division_filter' => $division->id,
                'award_id'        => $award->id,
                'member_id'       => $recipient->id,
                'reason'          => 'Great work',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('award_member', ['award_id' => $award->id, 'member_id' => $recipient->id]);
    }

    #[Test]
    public function the_navigation_badge_counts_what_each_user_can_see(): void
    {
        $division      = $this->createActiveDivision();
        $otherDivision = $this->createActiveDivision();
        $leader        = $this->createAdmin(['division_id' => $division->id, 'position' => Position::COMMANDING_OFFICER]);
        $plainAdmin    = $this->createAdmin(['division_id' => $otherDivision->id, 'position' => Position::MEMBER]);

        foreach ([$division->id, null, $otherDivision->id] as $divisionId) {
            MemberAward::factory()->create(['approved' => false, 'award_id' => Award::factory()->create(['division_id' => $divisionId])->id]);
        }

        $this->actingAs($leader);
        $this->assertSame('2', MemberAwardResource::getNavigationBadge());

        $this->actingAs($plainAdmin);
        $this->assertSame('1', MemberAwardResource::getNavigationBadge());
    }

    #[Test]
    public function bulk_approve_approves_only_pending_awards_and_notifies(): void
    {
        Notification::fake();

        $division           = $this->createActiveDivision();
        $division->settings = array_merge($division->settings, [
            'chat_alerts' => array_merge($division->settings['chat_alerts'], ['member_awarded' => 'members']),
        ]);
        $division->save();

        $leader   = $this->createSeniorLeader($division);
        $award    = Award::factory()->create(['division_id' => $division->id]);
        $pending  = MemberAward::factory()->pending()->create(['award_id' => $award->id, 'member_id' => $this->createMember(['division_id' => $division->id])->id, 'requester_id' => $leader->member_id]);
        $approved = MemberAward::factory()->approved()->create(['award_id' => $award->id, 'member_id' => $this->createMember(['division_id' => $division->id])->id]);

        $this->actingAs($leader);

        Livewire::test(MemberAwardResource\Pages\ListMemberAwards::class)
            ->assertTableBulkActionDoesNotExist('approve_and_notify')
            ->callTableBulkAction('approve', [$pending, $approved]);

        $this->assertTrue((bool) $pending->fresh()->approved);
        Notification::assertSentTo($pending->member, NotifyMemberAwardReceived::class);
        Notification::assertNotSentTo($approved->member, NotifyMemberAwardReceived::class);
        Notification::assertSentToOnce($division, NotifyDivisionMemberAwardsBulk::class);
    }
}
