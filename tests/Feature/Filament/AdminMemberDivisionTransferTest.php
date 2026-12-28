<?php

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\MemberResource\Pages\EditMember;
use App\Jobs\UpdateDivisionForMember;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class AdminMemberDivisionTransferTest extends TestCase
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
    public function the_division_cannot_be_changed_on_the_admin_edit_form(): void
    {
        Bus::fake();
        Notification::fake();

        $source = $this->createActiveDivision();
        $member = $this->createMember(['division_id' => $source->id]);

        $this->actingAs($this->createAdmin());

        Livewire::test(EditMember::class, ['record' => $member->id])
            ->assertFormFieldIsDisabled('division_id')
            ->fillForm(['division_id' => $this->createActiveDivision()->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($source->id, $member->refresh()->division_id);
        $this->assertDatabaseEmpty('transfers');
        Bus::assertNotDispatched(UpdateDivisionForMember::class);
    }

    #[Test]
    public function a_member_with_forum_groups_can_be_saved_on_the_admin_edit_form(): void
    {
        Bus::fake();
        Notification::fake();

        $member = $this->createMember([
            'division_id' => $this->createActiveDivision()->id,
            'groups'      => [79, 136, 66],
        ]);

        $this->actingAs($this->createAdmin());

        Livewire::test(EditMember::class, ['record' => $member->id])
            ->assertFormSet(['groups' => '79, 136, 66'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([79, 136, 66], $member->refresh()->groups);
    }
}
