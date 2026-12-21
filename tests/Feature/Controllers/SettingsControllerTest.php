<?php

namespace Tests\Feature\Controllers;

use App\Models\Handle;
use App\Models\MemberHandle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Traits\CreatesDivisions;
use Tests\Traits\CreatesMembers;

class SettingsControllerTest extends TestCase
{
    use CreatesDivisions;
    use CreatesMembers;
    use RefreshDatabase;

    #[Test]
    public function data_endpoint_returns_the_current_settings_and_member_context()
    {
        $division = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id]);
        Handle::create(['label' => 'Discord']);

        $this->actingAs($user)
            ->getJson(route('settings.data'))
            ->assertOk()
            ->assertJsonStructure([
                'settings'          => ['disable_animations', 'mobile_nav_side'],
                'member'            => ['name', 'canSyncAvatar', 'canRequestTransfer'],
                'partTimeDivisions' => ['available', 'selected'],
                'handles'           => ['types', 'current'],
                'transferableDivisions',
            ]);
    }

    #[Test]
    public function handle_types_list_hides_disabled_types_not_in_use_but_keeps_ones_the_member_already_has()
    {
        $user           = $this->createMemberWithUser();
        $enabled        = Handle::create(['label' => 'Steam', 'enabled' => true]);
        $disabledUnused = Handle::create(['label' => 'Old Platform', 'enabled' => false]);
        $disabledInUse  = Handle::create(['label' => 'Legacy Platform', 'enabled' => false]);

        MemberHandle::create([
            'member_id' => $user->member->id,
            'handle_id' => $disabledInUse->id,
            'value'     => 'SomeName',
            'primary'   => true,
        ]);

        $response = $this->actingAs($user)->getJson(route('settings.data'))->assertOk();

        $types = collect($response->json('handles.types'))->keyBy('label');

        $this->assertTrue($types['Steam']['enabled']);
        $this->assertFalse($types['Legacy Platform']['enabled']);
        $this->assertFalse($types->has('Old Platform'));
    }

    #[Test]
    public function update_persists_only_the_supported_appearance_keys()
    {
        $user = $this->createMemberWithUser();

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['disable_animations' => true, 'mobile_nav_side' => 'left'])
            ->assertOk();

        $fresh = $user->fresh();
        $this->assertTrue($fresh->settings()->get('disable_animations'));
        $this->assertSame('left', $fresh->settings()->get('mobile_nav_side'));
    }

    #[Test]
    public function update_rejects_an_invalid_nav_side()
    {
        $user = $this->createMemberWithUser();

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['mobile_nav_side' => 'sideways'])
            ->assertStatus(422);
    }

    #[Test]
    public function theme_can_be_switched_to_light()
    {
        $user = $this->createMemberWithUser();

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['theme' => 'light'])
            ->assertOk();

        $this->assertSame('light', $user->fresh()->settings()->get('theme'));

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['theme' => 'sepia'])
            ->assertStatus(422);
    }

    #[Test]
    public function accent_can_be_switched_to_a_supported_colour()
    {
        $user = $this->createMemberWithUser();

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['accent' => 'violet'])
            ->assertOk();

        $this->assertSame('violet', $user->fresh()->settings()->get('accent'));

        $this->actingAs($user)
            ->postJson(route('settings.update'), ['accent' => 'chartreuse'])
            ->assertStatus(422);
    }

    #[Test]
    public function accent_defaults_to_crimson_and_is_rendered_on_the_html_element()
    {
        $user = $this->createMemberWithUser();

        $this->actingAs($user)
            ->getJson(route('settings.data'))
            ->assertJsonPath('settings.accent', 'crimson');

        $this->actingAs($user)
            ->get(route('home'))
            ->assertSee('data-accent="crimson"', escape: false);

        $user->update(['settings' => [...$user->settings, 'accent' => 'emerald']]);

        $this->actingAs($user->fresh())
            ->get(route('home'))
            ->assertSee('data-accent="emerald"', escape: false)
            ->assertInertia(fn ($page) => $page->where('auth.user.settings.accent', 'emerald'));
    }

    #[Test]
    public function part_time_divisions_sync_to_active_divisions_only()
    {
        $division = $this->createActiveDivision();
        $partTime = $this->createActiveDivision();
        $user     = $this->createMemberWithUser(['division_id' => $division->id]);

        $this->actingAs($user)
            ->postJson(route('settings.part-time-divisions'), ['divisions' => [$partTime->id, 999999]])
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->assertTrue($user->member->partTimeDivisions()->where('divisions.id', $partTime->id)->exists());
    }

    #[Test]
    public function part_time_divisions_cannot_include_the_primary_or_an_excluded_division()
    {
        $primary  = $this->createActiveDivision();
        $allowed  = $this->createActiveDivision();
        $excluded = $this->createActiveDivision(['name' => 'Floater']);
        $user     = $this->createMemberWithUser(['division_id' => $primary->id]);

        $this->actingAs($user)
            ->postJson(route('settings.part-time-divisions'), ['divisions' => [$primary->id, $excluded->id, $allowed->id]])
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->assertSame([$allowed->id], $user->member->partTimeDivisions()->pluck('divisions.id')->all());
    }

    #[Test]
    public function settings_data_requires_authentication()
    {
        $this->getJson(route('settings.data'))->assertUnauthorized();
    }

    #[Test]
    public function ingame_handles_are_saved_when_value_matches_the_handle_format()
    {
        $user   = $this->createMemberWithUser();
        $handle = Handle::create(['label' => 'Steam', 'regex' => '/^[0-9]+$/']);

        $this->actingAs($user)
            ->postJson(route('settings.ingame-handles'), [
                'handles' => [
                    ['id' => '', 'handle_id' => $handle->id, 'value' => '76561198000000000', 'primary' => true],
                ],
            ])
            ->assertOk()
            ->assertJson(['count' => 1]);

        $this->assertDatabaseHas('handle_member', [
            'member_id' => $user->member->id,
            'handle_id' => $handle->id,
            'value'     => '76561198000000000',
        ]);
    }

    #[Test]
    public function ingame_handles_reject_a_value_that_fails_the_handle_format()
    {
        $user   = $this->createMemberWithUser();
        $handle = Handle::create([
            'label'      => 'Steam',
            'regex'      => '/^[0-9]+$/',
            'regex_hint' => 'Steam ID must be numeric.',
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('settings.ingame-handles'), [
                'handles' => [
                    ['id' => '', 'handle_id' => $handle->id, 'value' => 'not-numeric', 'primary' => true],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJson(['message' => 'Steam ID must be numeric.', 'index' => 0]);
        $this->assertDatabaseMissing('handle_member', ['member_id' => $user->member->id]);
    }

    #[Test]
    public function ingame_handles_error_reports_the_index_of_the_failing_row()
    {
        $user    = $this->createMemberWithUser();
        $steam   = Handle::create(['label' => 'Steam', 'regex' => '/^[0-9]+$/', 'regex_hint' => 'Steam ID must be numeric.']);
        $discord = Handle::create(['label' => 'Discord']);

        $response = $this->actingAs($user)
            ->postJson(route('settings.ingame-handles'), [
                'handles' => [
                    ['id' => '', 'handle_id' => $discord->id, 'value' => 'ValidName', 'primary' => true],
                    ['id' => '', 'handle_id' => $steam->id, 'value' => 'not-numeric', 'primary' => false],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJson(['message' => 'Steam ID must be numeric.', 'index' => 1]);
        $this->assertDatabaseMissing('handle_member', ['member_id' => $user->member->id]);
    }

    #[Test]
    public function ingame_handles_store_a_steam_profile_url_as_a_steamid64()
    {
        $user  = $this->createMemberWithUser();
        $steam = Handle::create([
            'label' => 'Steam Profile',
            'type'  => Handle::STEAM_PROFILE,
            'regex' => '/^7656119[0-9]{10}$/',
        ]);

        $this->actingAs($user)
            ->postJson(route('settings.ingame-handles'), [
                'handles' => [
                    ['id' => '', 'handle_id' => $steam->id, 'value' => 'https://steamcommunity.com/profiles/76561197968443902/', 'primary' => true],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('handle_member', [
            'member_id' => $user->member->id,
            'value'     => '76561197968443902',
        ]);
    }

    #[Test]
    public function ingame_handles_error_lists_every_failing_row()
    {
        $user  = $this->createMemberWithUser();
        $steam = Handle::create(['label' => 'Steam', 'regex' => '/^[0-9]+$/', 'regex_hint' => 'Steam ID must be numeric.']);

        $response = $this->actingAs($user)
            ->postJson(route('settings.ingame-handles'), [
                'handles' => [
                    ['id' => '', 'handle_id' => $steam->id, 'value' => 'bad-one', 'primary' => true],
                    ['id' => '', 'handle_id' => $steam->id, 'value' => '12345', 'primary' => false],
                    ['id' => '', 'handle_id' => $steam->id, 'value' => 'bad-two', 'primary' => false],
                ],
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors', [
            'handles.0.value' => ['Steam ID must be numeric.'],
            'handles.2.value' => ['Steam ID must be numeric.'],
        ]);
    }

    #[Test]
    public function the_settings_payload_gives_the_client_a_pattern_only_where_it_is_safe()
    {
        $user = $this->createMemberWithUser();
        Handle::create(['label' => 'Tagged', 'enabled' => true, 'regex' => '/^[a-z]{3,8}\z/']);
        Handle::create(['label' => 'Steam', 'enabled' => true, 'type' => Handle::STEAM_PROFILE, 'regex' => '/^7656119[0-9]{10}$/']);
        Handle::create(['label' => 'Free', 'enabled' => true]);

        $types = collect($this->actingAs($user)->getJson(route('settings.data'))->json('handles.types'))->keyBy('label');

        $this->assertSame(['source' => '^[a-z]{3,8}$', 'flags' => ''], $types['Tagged']['pattern']);
        $this->assertNull($types['Steam']['pattern']);
        $this->assertNull($types['Free']['pattern']);
    }
}
