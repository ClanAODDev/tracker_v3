<?php

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\PendingDiscordResource\Pages\ListPendingDiscord;
use App\Models\Division;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PendingDiscordResourceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_list_shows_each_registrations_chosen_division(): void
    {
        Filament::setCurrentPanel('admin');
        $division = Division::factory()->create(['name' => 'Chosen Division']);
        $chosen   = User::factory()->pending()->create(['pending_division_id' => $division->id]);
        $unknown  = User::factory()->pending()->create(['pending_division_id' => null]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListPendingDiscord::class)
            ->assertCanSeeTableRecords([$chosen, $unknown])
            ->assertTableColumnStateSet('pendingDivision.name', 'Chosen Division', $chosen)
            ->assertSee('Unknown');
    }
}
