<?php

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\HandleResource\Pages\CreateHandle;
use App\Filament\Admin\Resources\HandleResource\Pages\EditHandle;
use App\Models\Handle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesMembers;

class HandleResourceTest extends TestCase
{
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function admin_can_create_a_handle_type_with_a_validation_regex(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm([
                'label'      => 'Steam',
                'type'       => 'steam',
                'regex'      => '/^[0-9]+$/',
                'regex_hint' => 'Steam ID must be numeric.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('handles', [
            'label'      => 'Steam',
            'regex'      => '/^[0-9]+$/',
            'regex_hint' => 'Steam ID must be numeric.',
        ]);
    }

    #[Test]
    public function a_handle_label_cannot_repeat_an_existing_label_in_another_case(): void
    {
        Handle::create(['label' => 'Battle Tag', 'type' => 'battle_tag']);
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm(['label' => 'battle tag', 'type' => 'battle-tag-two'])
            ->call('create')
            ->assertHasFormErrors(['label']);
    }

    #[Test]
    public function admin_cannot_save_an_invalid_regex_pattern(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm([
                'label' => 'Rejected Pattern Test',
                'type'  => 'rejected-pattern-test',
                'regex' => 'not a valid pattern [',
            ])
            ->call('create')
            ->assertHasFormErrors(['regex']);

        $this->assertDatabaseMissing('handles', ['label' => 'Rejected Pattern Test']);
    }

    #[Test]
    public function selecting_a_quick_pattern_fills_in_the_regex_and_hint(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm(['label' => 'Discord', 'type' => 'discord'])
            ->set('data.regex_preset', 'discord')
            ->assertSet('data.regex', '/^[a-z0-9_.]{2,32}$/')
            ->assertSet(
                'data.regex_hint',
                'Discord usernames are lowercase letters, numbers, underscores, and periods (2-32 characters).',
            )
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('handles', [
            'label' => 'Discord',
            'regex' => '/^[a-z0-9_.]{2,32}$/',
        ]);
    }

    #[Test]
    public function new_handle_types_default_to_enabled(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm(['label' => 'Steam', 'type' => 'steam'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('handles', ['label' => 'Steam', 'enabled' => true]);
    }

    #[Test]
    public function an_admin_can_disable_an_existing_handle_type(): void
    {
        $this->actingAs($this->createAdmin());
        $handle = Handle::factory()->create(['label' => 'Epic Games', 'enabled' => true]);

        Livewire::test(EditHandle::class, ['record' => $handle->getRouteKey()])
            ->fillForm(['enabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($handle->fresh()->enabled);
    }

    #[Test]
    public function a_stored_profile_url_with_stray_whitespace_saves_trimmed()
    {
        $this->actingAs($this->createAdmin());
        $handle = Handle::factory()->create(['url' => ' https://profile.worldofwarships.eu/statistics/']);

        Livewire::test(EditHandle::class, ['record' => $handle->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('https://profile.worldofwarships.eu/statistics/', $handle->fresh()->url);
    }

    #[Test]
    public function an_entered_profile_url_with_invisible_characters_saves_trimmed()
    {
        $this->actingAs($this->createAdmin());
        $handle = Handle::factory()->create();

        Livewire::test(EditHandle::class, ['record' => $handle->getRouteKey()])
            ->fillForm(['url' => "\u{FEFF}\u{00A0}https://steamcommunity.com/profiles/ "])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('https://steamcommunity.com/profiles/', $handle->fresh()->url);
    }

    #[Test]
    public function entering_a_label_fills_in_the_type(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm(['label' => 'Arc Raiders ID'])
            ->assertSchemaStateSet(['type' => 'arc_raiders_id'])
            ->fillForm(['label' => 'Arc Raiders Name'])
            ->assertSchemaStateSet(['type' => 'arc_raiders_name']);
    }

    #[Test]
    public function a_manually_entered_type_is_not_overwritten(): void
    {
        $this->actingAs($this->createAdmin());

        Livewire::test(CreateHandle::class)
            ->fillForm(['label' => 'Arc Raiders ID'])
            ->fillForm(['type' => 'embark-id'])
            ->fillForm(['label' => 'Embark ID'])
            ->assertSchemaStateSet(['type' => 'embark-id']);
    }

    #[Test]
    public function renaming_an_existing_handle_type_keeps_its_type(): void
    {
        $this->actingAs($this->createAdmin());

        $handle = Handle::create(['label' => 'UPlay', 'type' => 'uplay']);

        Livewire::test(EditHandle::class, ['record' => $handle->getRouteKey()])
            ->fillForm(['label' => 'Ubisoft Connect'])
            ->assertSchemaStateSet(['type' => 'uplay'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('uplay', $handle->fresh()->type);
    }
}
