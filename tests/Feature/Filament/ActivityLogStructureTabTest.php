<?php

namespace Tests\Feature\Filament;

use App\Enums\ActivityType;
use App\Enums\Position;
use App\Enums\Rank;
use App\Filament\Mod\Resources\ActivityResource\Pages\ListActivities;
use App\Models\Activity;
use App\Models\Member;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class ActivityLogStructureTabTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private User $seniorLeader;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('mod');

        $division           = $this->createActiveDivision();
        $this->seniorLeader = $this->createSeniorLeader($division, [
            'rank'     => Rank::STAFF_SERGEANT,
            'position' => Position::MEMBER,
        ]);
        $this->member = $this->createMember([
            'rank'        => Rank::PRIVATE,
            'division_id' => $division->id,
        ]);

        $this->actingAs($this->seniorLeader);
    }

    #[Test]
    public function the_structure_tab_lists_only_structure_moves_with_from_and_to(): void
    {
        $this->member->recordActivity(ActivityType::STRUCTURE_MOVE, [
            'from' => 'Alpha Platoon',
            'to'   => 'Bravo Platoon',
        ]);
        $this->member->recordActivity(ActivityType::RECRUITED, []);

        $move    = Activity::where('name', ActivityType::STRUCTURE_MOVE)->sole();
        $recruit = Activity::where('name', ActivityType::RECRUITED)->sole();

        Livewire::test(ListActivities::class)
            ->set('activeTab', 'structure')
            ->assertCanSeeTableRecords([$move])
            ->assertCanNotSeeTableRecords([$recruit])
            ->assertSee('From Alpha Platoon → To Bravo Platoon');
    }

    #[Test]
    public function a_structure_move_from_unassigned_says_so(): void
    {
        $this->member->recordActivity(ActivityType::STRUCTURE_MOVE, [
            'from' => 'Unassigned',
            'to'   => 'Bravo Platoon',
        ]);

        Livewire::test(ListActivities::class)
            ->set('activeTab', 'structure')
            ->assertSee('From Unassigned → To Bravo Platoon');
    }
}
