<?php

namespace Tests\Feature\Filament;

use App\Authorization\PermissionManager;
use App\Enums\Ability;
use App\Enums\Role;
use App\Filament\Admin\Pages\ChristmasTheme;
use App\Models\SiteSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class ChristmasThemePageTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('admin');
        $this->admin = User::factory()->admin()->create();
    }

    #[Test]
    public function the_page_is_closed_to_everyone_until_the_permission_is_granted(): void
    {
        $this->actingAs($this->admin)->get(ChristmasTheme::getUrl())->assertForbidden();

        app(PermissionManager::class)->grant($this->admin, Ability::ManageChristmasTheme, $this->admin, 'test');

        $this->actingAs($this->admin)->get(ChristmasTheme::getUrl())->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::SENIOR_LEADER]))->get(ChristmasTheme::getUrl())->assertForbidden();
    }

    #[Test]
    public function the_theme_is_off_by_default_and_flipping_the_toggle_saves_immediately(): void
    {
        $this->actingAs($this->admin);
        app(PermissionManager::class)->grant($this->admin, Ability::ManageChristmasTheme, $this->admin, 'test');

        $this->assertFalse(SiteSetting::christmasThemeEnabled());

        Livewire::test(ChristmasTheme::class)
            ->assertSet('enabled', false)
            ->set('enabled', true);

        $this->assertTrue(SiteSetting::christmasThemeEnabled());

        Livewire::test(ChristmasTheme::class)
            ->assertSet('enabled', true)
            ->set('enabled', false);

        $this->assertFalse(SiteSetting::christmasThemeEnabled());
    }

    #[Test]
    public function the_shared_prop_reflects_the_site_wide_switch(): void
    {
        $division = $this->createActiveDivision();
        $member   = $this->createMemberWithUser(['division_id' => $division->id]);

        SiteSetting::put(SiteSetting::CHRISTMAS_THEME, false);

        $this->actingAs($member)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('christmasThemeEnabled', false));

        SiteSetting::put(SiteSetting::CHRISTMAS_THEME, true);

        $this->actingAs($member)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('christmasThemeEnabled', true));
    }
}
