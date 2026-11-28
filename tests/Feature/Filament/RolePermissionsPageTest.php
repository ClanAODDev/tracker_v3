<?php

namespace Tests\Feature\Filament;

use App\Enums\Ability;
use App\Enums\Role;
use App\Filament\Admin\Pages\RolePermissions;
use App\Models\AbilityAudit;
use App\Models\RoleAbility;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RolePermissionsPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->admin = User::factory()->admin()->create();
    }

    #[Test]
    public function only_users_who_can_manage_permissions_can_open_it(): void
    {
        $this->actingAs($this->admin)->get(RolePermissions::getUrl())->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::SENIOR_LEADER]))->get(RolePermissions::getUrl())->assertForbidden();
    }

    private function cell(Role $role, Ability $ability): string
    {
        return "grants.{$role->value}.{$ability->value}";
    }

    #[Test]
    public function it_shows_every_roles_current_abilities_side_by_side(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RolePermissions::class)
            ->assertSet($this->cell(Role::OFFICER, Ability::AccessModPanel), true)
            ->assertSet($this->cell(Role::OFFICER, Ability::AccessAdminPanel), false)
            ->assertSet($this->cell(Role::ADMIN, Ability::AccessAdminPanel), true)
            ->assertSet($this->cell(Role::MEMBER, Ability::AccessModPanel), false)
            ->assertSee('Senior Leader')
            ->assertSee('Transfers and member requests');
    }

    #[Test]
    public function saving_requires_a_reason_and_records_changes_across_roles(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RolePermissions::class)
            ->set($this->cell(Role::OFFICER, Ability::Recruit), false)
            ->set($this->cell(Role::SENIOR_LEADER, Ability::DemoteMembers), true)
            ->callAction('save', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertTrue(RoleAbility::where('role', Role::OFFICER)->where('ability', Ability::Recruit->value)->exists());

        $page = Livewire::test(RolePermissions::class)
            ->set($this->cell(Role::OFFICER, Ability::Recruit), false)
            ->set($this->cell(Role::SENIOR_LEADER, Ability::DemoteMembers), true)
            ->callAction('save', data: ['reason' => 'Demotions move to senior leaders'])
            ->assertHasNoActionErrors()
            ->assertNotified('Saved 2 changes');

        $this->assertSame(0, $page->instance()->unsavedChanges());
        $this->assertFalse(RoleAbility::where('role', Role::OFFICER)->where('ability', Ability::Recruit->value)->exists());
        $this->assertTrue(RoleAbility::where('role', Role::SENIOR_LEADER)->where('ability', Ability::DemoteMembers->value)->exists());
        $this->assertSame(2, AbilityAudit::where('reason', 'Demotions move to senior leaders')->count());
    }

    #[Test]
    public function a_single_cell_can_be_reset_to_its_default(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RolePermissions::class)
            ->set($this->cell(Role::OFFICER, Ability::Recruit), false)
            ->call('resetCell', Role::OFFICER->value, Ability::Recruit->value)
            ->assertSet($this->cell(Role::OFFICER, Ability::Recruit), true)
            ->set($this->cell(Role::MEMBER, Ability::ManageUsers), true)
            ->call('resetCell', Role::MEMBER->value, Ability::ManageUsers->value)
            ->assertSet($this->cell(Role::MEMBER, Ability::ManageUsers), false);
    }

    #[Test]
    public function unsaved_changes_can_be_discarded(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(RolePermissions::class)
            ->set($this->cell(Role::OFFICER, Ability::Recruit), false);

        $this->assertSame(1, $page->instance()->unsavedChanges());

        $page->callAction('discard')->assertSet($this->cell(Role::OFFICER, Ability::Recruit), true);
        $this->assertSame(0, $page->instance()->unsavedChanges());
    }

    #[Test]
    public function resetting_a_role_restores_its_defaults(): void
    {
        $this->actingAs($this->admin);
        RoleAbility::where('role', Role::OFFICER)->delete();

        Livewire::test(RolePermissions::class)
            ->assertSet($this->cell(Role::OFFICER, Ability::AccessModPanel), false)
            ->callAction('resetRole', data: ['role' => Role::OFFICER->value, 'reason' => 'Undo experiment'])
            ->assertHasNoActionErrors()
            ->assertSet($this->cell(Role::OFFICER, Ability::AccessModPanel), true);

        $this->assertTrue(RoleAbility::where('role', Role::OFFICER)->where('ability', Ability::AccessModPanel->value)->exists());
    }

    #[Test]
    public function administrators_always_keep_manage_permissions(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RolePermissions::class)
            ->assertSet($this->cell(Role::ADMIN, Ability::ManagePermissions), true)
            ->set($this->cell(Role::ADMIN, Ability::ManagePermissions), false)
            ->set($this->cell(Role::ADMIN, Ability::ViewAdminPages), false)
            ->callAction('save', data: ['reason' => 'Trim admin access'])
            ->assertHasNoActionErrors();

        $this->assertTrue(RoleAbility::where('role', Role::ADMIN)->where('ability', Ability::ManagePermissions->value)->exists());
        $this->assertFalse(RoleAbility::where('role', Role::ADMIN)->where('ability', Ability::ViewAdminPages->value)->exists());
    }

    #[Test]
    public function the_save_dialog_summarises_the_changes_by_role(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(RolePermissions::class)
            ->set($this->cell(Role::OFFICER, Ability::Recruit), false)
            ->set($this->cell(Role::SENIOR_LEADER, Ability::DemoteMembers), true);

        $this->assertSame([
            'Senior Leader' => ['granted' => ['Demote Members'], 'removed' => []],
            'Officer'       => ['granted' => [], 'removed' => ['Recruit']],
        ], $page->instance()->changeSummary());

        $page->mountAction('save')->assertActionMounted('save');
    }
}
