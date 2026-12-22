<?php

namespace Tests\Feature\Filament;

use App\Filament\Mod\Resources\DiscordTimeoutResource;
use App\Filament\Mod\Resources\DiscordTimeoutResource\Pages\ListDiscordTimeouts;
use App\Models\DiscordTimeout;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class DiscordTimeoutResourceTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('mod');
    }

    private function timeoutFor(string $discordId, $until = null): DiscordTimeout
    {
        return DiscordTimeout::create(['discord_id' => $discordId, 'until' => $until ?? now()->addDay()]);
    }

    #[Test]
    public function an_officer_sees_timeouts_for_their_own_division_only(): void
    {
        $division = $this->createActiveDivision();
        $other    = $this->createActiveDivision();
        $officer  = $this->createOfficer($division);
        $ours     = $this->timeoutFor($this->createMember(['division_id' => $division->id, 'discord_id' => '111'])->discord_id);
        $theirs   = $this->timeoutFor($this->createMember(['division_id' => $other->id, 'discord_id' => '222'])->discord_id);
        $stranger = $this->timeoutFor('333');

        $this->actingAs($officer);

        $this->get(DiscordTimeoutResource::getUrl())->assertOk()->assertSee('Discord Timeouts');

        Livewire::test(ListDiscordTimeouts::class)
            ->assertCanSeeTableRecords([$ours])
            ->assertCanNotSeeTableRecords([$theirs, $stranger]);
    }

    #[Test]
    public function an_admin_sees_every_timeout_including_non_members(): void
    {
        $division = $this->createActiveDivision();
        $member   = $this->timeoutFor($this->createMember(['division_id' => $division->id, 'discord_id' => '111'])->discord_id);
        $stranger = $this->timeoutFor('333');

        $this->actingAs($this->createAdmin());

        Livewire::test(ListDiscordTimeouts::class)
            ->assertCanSeeTableRecords([$member, $stranger]);
    }

    #[Test]
    public function ended_timeouts_are_hidden_until_the_filter_is_removed(): void
    {
        $division = $this->createActiveDivision();
        $ended    = $this->timeoutFor($this->createMember(['division_id' => $division->id, 'discord_id' => '111'])->discord_id, now()->subHour());

        $this->actingAs($this->createAdmin());

        Livewire::test(ListDiscordTimeouts::class)
            ->assertCanNotSeeTableRecords([$ended])
            ->removeTableFilter('active')
            ->assertCanSeeTableRecords([$ended]);
    }

    #[Test]
    public function the_list_is_read_only(): void
    {
        $this->actingAs($this->createAdmin());

        $this->assertFalse(DiscordTimeoutResource::canCreate());
        $this->assertFalse(DiscordTimeoutResource::canEdit(new DiscordTimeout));
        $this->assertFalse(DiscordTimeoutResource::canDelete(new DiscordTimeout));
    }

    #[Test]
    public function someone_without_panel_access_cannot_open_it(): void
    {
        $this->actingAs($this->createMemberWithUser());

        $this->assertFalse(DiscordTimeoutResource::canAccess());
    }
}
