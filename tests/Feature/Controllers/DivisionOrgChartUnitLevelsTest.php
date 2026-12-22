<?php

namespace Tests\Feature\Controllers;

use App\Models\Division;
use App\Models\DivisionUnitLevel;
use App\Models\Unit;
use App\Models\User;
use App\Services\Units\OrgChartEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DivisionOrgChartUnitLevelsTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function members_move_between_units_on_a_three_level_division(): void
    {
        [$officer, $division, $company, $platoon, $squadA, $squadB] = $this->threeLevelDivision();
        $member                                                     = $this->createMember(['division_id' => $division->id, 'unit_id' => $squadA->id]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $squadB->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($squadB->id, $member->fresh()->unit_id);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $company->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($company->id, $member->fresh()->unit_id);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => null]])
            ->assertSessionHasNoErrors();
        $this->assertNull($member->fresh()->unit_id);
    }

    #[Test]
    public function the_editor_payload_lists_every_level_with_its_division_labels(): void
    {
        [$officer, $division, $company, $platoon, $squadA, $squadB] = $this->threeLevelDivision();

        $this->actingAs($officer)
            ->get(route('division.structure', $division->slug))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('editor.full', true)
                ->has('editor.units', 4)
                ->where('editor.units', function ($units) use ($company, $platoon, $squadA, $squadB) {
                    $labels = collect($units)->pluck('levelLabel', 'id')->sortKeys()->all();

                    return $labels === [
                        $company->id => 'Company',
                        $platoon->id => 'Platoon',
                        $squadA->id  => 'Squad',
                        $squadB->id  => 'Squad',
                    ] && collect($units)->every(fn ($unit) => $unit['canReceive'] === true);
                }));
    }

    #[Test]
    public function the_activity_trail_names_the_full_path_on_a_three_level_division(): void
    {
        [$officer, $division, , , $squadA] = $this->threeLevelDivision();
        $member                            = $this->createMember(['division_id' => $division->id, 'unit_id' => null]);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $squadA->id]])
            ->assertSessionHasNoErrors();

        $this->actingAs($officer)
            ->get(route('division', $division->slug))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('recentActivity.0.targets.0.detail', 'From Unassigned → To ' . $squadA->trailLabel()));
        $this->assertSame(3, substr_count($squadA->trailLabel(), '/') + 1);
    }

    #[Test]
    public function a_company_leader_manages_the_whole_subtree_but_a_platoon_leader_only_theirs(): void
    {
        [$officer, $division, $company, $platoon, $squadA, $squadB] = $this->threeLevelDivision();
        $otherPlatoon                                               = Unit::factory()->childOf($company)->create();
        $otherSquad                                                 = Unit::factory()->childOf($otherPlatoon)->create();
        $grunt                                                      = $this->createMember(['division_id' => $division->id, 'unit_id' => $squadA->id]);

        $platoonLeader = $this->createMemberWithUser(['division_id' => $division->id, 'unit_id' => $platoon->id]);
        $this->makeLeader($platoonLeader, $platoon);

        $this->saveMoves($platoonLeader, $division, [['guid' => $grunt->guid, 'unit_id' => $otherSquad->id]])
            ->assertSessionHasErrors('structure');
        $this->saveMoves($platoonLeader, $division, [['guid' => $grunt->guid, 'unit_id' => $squadB->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($squadB->id, $grunt->fresh()->unit_id);

        $companyLeader = $this->createMemberWithUser(['division_id' => $division->id, 'unit_id' => $company->id]);
        $this->makeLeader($companyLeader, $company);

        $this->saveMoves($companyLeader, $division, [['guid' => $grunt->guid, 'unit_id' => $otherSquad->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($otherSquad->id, $grunt->fresh()->unit_id);
    }

    #[Test]
    public function members_move_on_a_single_level_division(): void
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;
        DivisionUnitLevel::where('division_id', $division->id)->where('depth', '>', 1)->delete();
        DivisionUnitLevel::where('division_id', $division->id)->where('depth', 1)->update(['label' => 'Legion', 'label_plural' => 'Legions']);
        $legionA = $this->createPlatoon($division);
        $legionB = $this->createPlatoon($division);
        $member  = $this->createMember(['division_id' => $division->id, 'unit_id' => $legionA->id]);

        $this->actingAs($officer)
            ->get(route('division.structure', $division->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('editor.units', fn ($units) => collect($units)->pluck('levelLabel')->unique()->all() === ['Legion']));

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => $legionB->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame($legionB->id, $member->fresh()->unit_id);

        $this->saveMoves($officer, $division, [['guid' => $member->guid, 'unit_id' => null]])
            ->assertSessionHasNoErrors();
        $this->assertNull($member->fresh()->unit_id);
    }

    #[Test]
    public function the_chart_renders_for_three_level_and_single_level_divisions(): void
    {
        [$officer, $division] = $this->threeLevelDivision();

        $this->actingAs($officer)
            ->get(route('division.structure', $division->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('tree'));

        $single = $this->createOfficer();
        $solo   = $single->member->division;
        DivisionUnitLevel::where('division_id', $solo->id)->where('depth', '>', 1)->delete();
        $this->createPlatoon($solo);

        $this->actingAs($single)
            ->get(route('division.structure', $solo->slug))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('tree'));
    }

    private function threeLevelDivision(): array
    {
        $officer  = $this->createOfficer();
        $division = $officer->member->division;

        DivisionUnitLevel::where('division_id', $division->id)->where('depth', 1)->update(['label' => 'Company', 'label_plural' => 'Companies']);
        DivisionUnitLevel::where('division_id', $division->id)->where('depth', 2)->update(['label' => 'Platoon', 'label_plural' => 'Platoons']);
        DivisionUnitLevel::updateOrCreate(
            ['division_id' => $division->id, 'depth' => 3],
            ['label' => 'Squad', 'label_plural' => 'Squads', 'leader_title' => 'Squad Leader']
        );

        $company = $this->createPlatoon($division);
        $platoon = Unit::factory()->childOf($company)->create();
        $squadA  = Unit::factory()->childOf($platoon)->create();
        $squadB  = Unit::factory()->childOf($platoon)->create();

        return [$officer, $division->fresh(), $company, $platoon, $squadA, $squadB];
    }

    private function saveMoves(User $actor, Division $division, array $moves): TestResponse
    {
        return $this->actingAs($actor)->post(route('division.structure.update', $division->slug), [
            'version' => app(OrgChartEditor::class)->fingerprint($division),
            'moves'   => $moves,
        ]);
    }
}
