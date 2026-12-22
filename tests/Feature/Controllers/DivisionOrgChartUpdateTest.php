<?php

namespace Tests\Feature\Controllers;

use App\Enums\ActivityType;
use App\Enums\Position;
use App\Enums\Role;
use App\Models\Division;
use App\Models\User;
use App\Services\DivisionShowService;
use App\Services\Units\OrgChartEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DivisionOrgChartUpdateTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function an_officer_gets_an_editor_payload(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $this->createPlatoon($division);

        $this->actingAs($officer)
            ->get(route('division.structure', $division->slug))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('editor.saveUrl', route('division.structure.update', $division->slug))
                ->where('editor.full', true)
                ->where('editor.maxMoves', OrgChartEditor::MAX_MOVES)
                ->has('editor.units')
                ->has('editor.members'));
    }

    #[Test]
    public function a_regular_member_gets_no_editor_payload(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $this->createPlatoon($division);
        $member = $this->createMemberWithUser(['division_id' => $division->id]);

        $this->actingAs($member)
            ->get(route('division.structure', $division->slug))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('editor', null));
    }

    #[Test]
    public function an_officer_can_move_an_unassigned_member_into_a_unit(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $member   = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($platoon->id, $member->fresh()->unit_id);
    }

    #[Test]
    public function a_structure_move_appears_in_the_division_feed(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $member   = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasNoErrors();

        $feed = app(DivisionShowService::class)->getShowData($division)->recentActivity;

        $this->assertSame(ActivityType::STRUCTURE_MOVE, $feed->first()['type']);
        $this->assertSame(1, $feed->first()['events']->count());
    }

    #[Test]
    public function the_division_feed_shows_where_a_structure_move_came_from_and_went_to(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $member   = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasNoErrors();

        $this->actingAs($officer)
            ->get(route('division', $division->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('recentActivity.0.targets.0.detail', 'From Unassigned → To ' . $platoon->trailLabel()));
    }

    #[Test]
    public function a_stale_chart_is_refused_and_nothing_moves(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $other    = $this->createPlatoon($division);
        $member   = $this->createMember(['division_id' => $division->id, 'unit_id' => $platoon->id]);
        $version  = $this->version($division);

        $member->update(['unit_id' => $other->id]);

        $this->actingAs($officer)
            ->post(route('division.structure.update', $division->slug), [
                'version' => $version,
                'moves'   => [['guid' => $member->guid, 'unit_id' => null]],
            ])
            ->assertSessionHasErrors('structure');

        $this->assertSame($other->id, $member->fresh()->unit_id);
    }

    #[Test]
    public function a_platoon_leader_can_only_move_people_within_their_platoon(): void
    {
        $officer    = $this->createOfficer();
        $division   = $officer->member->division;
        $mine       = $this->createPlatoon($division);
        $theirs     = $this->createPlatoon($division);
        $mySquad    = $this->createSquad($mine);
        $theirSquad = $this->createSquad($theirs);
        $leader     = $this->createMemberWithUser(['division_id' => $division->id, 'unit_id' => $mine->id]);
        $this->makeLeader($leader, $mine);
        $grunt = $this->createMember(['division_id' => $division->id, 'unit_id' => $mySquad->id]);

        $this->saveMoves($leader, $division, [['guid' => $grunt->guid, 'unit_id' => $theirSquad->id]])
            ->assertSessionHasErrors('structure');
        $this->assertSame($mySquad->id, $grunt->fresh()->unit_id);

        $this->saveMoves($leader, $division, [['guid' => $grunt->guid, 'unit_id' => $mine->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($mine->id, $grunt->fresh()->unit_id);
    }

    #[Test]
    public function a_platoon_leader_can_move_their_member_to_unassigned(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $mine     = $this->createPlatoon($division);
        $mySquad  = $this->createSquad($mine);
        $leader   = $this->createMemberWithUser(['division_id' => $division->id, 'unit_id' => $mine->id]);
        $this->makeLeader($leader, $mine);
        $grunt = $this->createMember(['division_id' => $division->id, 'unit_id' => $mySquad->id]);

        $this->saveMoves($leader, $division, [['guid' => $grunt->guid, 'unit_id' => null]])
            ->assertSessionHasNoErrors();

        $this->assertNull($grunt->fresh()->unit_id);
    }

    #[Test]
    public function a_unit_leader_cannot_be_moved(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $leader   = $this->createPlatoonLeader($platoon, ['division_id' => $division->id]);

        $this->saveMoves($officer, $division, [['guid' => $leader->guid, 'unit_id' => null]])
            ->assertSessionHasErrors('structure');

        $this->assertSame($platoon->id, $leader->fresh()->unit_id);
    }

    #[Test]
    public function command_staff_and_clan_admins_are_never_movable_or_listed(): void
    {
        $officer   = $this->createOfficer();
        $division  = $officer->member->division;
        $platoon   = $this->createPlatoon($division);
        $commander = $this->createCommander($division, ['unit_id' => null]);
        $clanAdmin = $this->createMember(['division_id' => $division->id, 'unit_id' => null, 'position' => Position::CLAN_ADMIN]);

        $listed = collect(app(OrgChartEditor::class)->editorFor($officer, $division)['members'])->pluck('guid');
        $this->assertNotContains($commander->guid, $listed);
        $this->assertNotContains($clanAdmin->guid, $listed);

        $this->saveMoves($officer, $division, [['guid' => $commander->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasErrors('structure');

        $this->saveMoves($officer, $division, [['guid' => $clanAdmin->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasErrors('structure');

        $this->assertNull($commander->fresh()->unit_id);
        $this->assertNull($clanAdmin->fresh()->unit_id);
    }

    #[Test]
    public function a_save_cannot_exceed_the_move_cap(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $this->createPlatoon($division);

        $this->saveMoves($officer, $division, array_fill(0, OrgChartEditor::MAX_MOVES + 1, ['guid' => 'unknown', 'unit_id' => null]))
            ->assertSessionHasErrors('moves');
    }

    #[Test]
    public function a_regular_member_cannot_save(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $member   = $this->createMemberWithUser(['division_id' => $division->id]);

        $this->saveMoves($member, $division, [['guid' => $member->member->guid, 'unit_id' => $platoon->id]])
            ->assertForbidden();
    }

    #[Test]
    public function an_admin_with_manage_all_units_can_move_members_in_any_division(): void
    {
        $division = Division::factory()->create();
        $platoon  = $this->createPlatoon($division);
        $member   = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);
        $admin    = $this->createOfficer(null, [], ['role' => Role::ADMIN]);

        $this->saveMoves($admin, $division, [['guid' => $member->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame($platoon->id, $member->fresh()->unit_id);
    }

    #[Test]
    public function a_save_naming_a_member_outside_the_division_is_refused(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $outsider = $this->createMember(['division_id' => Division::factory()->create()->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $outsider->guid, 'unit_id' => $platoon->id]])
            ->assertSessionHasErrors('structure');

        $this->assertNull($outsider->fresh()->unit_id);
    }

    #[Test]
    public function a_save_naming_a_unit_outside_the_division_is_refused(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $this->createPlatoon($division);
        $foreignUnit = $this->createPlatoon(Division::factory()->create());
        $member      = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $foreignUnit->id]])
            ->assertSessionHasErrors('structure');

        $this->assertNull($member->fresh()->unit_id);
    }

    #[Test]
    public function a_squad_leader_cannot_be_moved(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        $platoon  = $this->createPlatoon($division);
        $squad    = $this->createSquad($platoon);
        $leader   = $this->createSquadLeader($squad, ['division_id' => $division->id]);

        $this->saveMoves($officer, $division, [['guid' => $leader->guid, 'unit_id' => null]])
            ->assertSessionHasErrors('structure');

        $this->assertSame($squad->id, $leader->fresh()->unit_id);
    }

    private function saveMoves(User $actor, $division, array $moves): TestResponse
    {
        return $this->actingAs($actor)->post(route('division.structure.update', $division->slug), [
            'version' => $this->version($division),
            'moves'   => $moves,
        ]);
    }

    private function version($division): string
    {
        return app(OrgChartEditor::class)->fingerprint($division);
    }
}
