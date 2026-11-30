<?php

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\MemberRequestResource\Pages\EditMemberRequest;
use App\Filament\Admin\Resources\MemberRequestResource\Pages\ListMemberRequests;
use App\Models\MemberRequest;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class AdminMemberRequestResourceTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
    }

    #[Test]
    public function an_admin_can_edit_and_save_a_member_request(): void
    {
        $division = $this->createActiveDivision();
        $request  = MemberRequest::create([
            'member_id'    => $this->createMember(['division_id' => $division->id])->id,
            'requester_id' => $this->createMember(['division_id' => $division->id])->id,
            'division_id'  => $division->id,
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditMemberRequest::class, ['record' => $request->getRouteKey()])
            ->fillForm(['notes' => 'Checked by IT'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Checked by IT', $request->fresh()->notes);
    }

    #[Test]
    public function the_admin_list_shows_member_requests(): void
    {
        $division = $this->createActiveDivision();
        $request  = MemberRequest::create([
            'member_id'    => $this->createMember(['division_id' => $division->id])->id,
            'requester_id' => $this->createMember(['division_id' => $division->id])->id,
            'division_id'  => $division->id,
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListMemberRequests::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$request]);
    }
}
