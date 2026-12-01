<?php

namespace Tests\Unit;

use App\Channels\Messages\BotChannelMessage;
use App\Models\Division;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BotChannelMessageLogoTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function discord_messages_use_the_current_tracker_logo(): void
    {
        $message = (new BotChannelMessage((new AnonymousNotifiable)->route('it_team', '123456789012345678')))
            ->title('Test')
            ->target('it_team')
            ->message('Hello')
            ->send();

        $icon = $message['body']['embeds'][0]['author']['icon_url'];

        $this->assertSame(asset('images/logo-tron.png'), $icon);
        $this->assertFileExists(public_path('images/logo-tron.png'));
    }

    #[Test]
    public function a_division_without_a_logo_falls_back_to_a_png_discord_can_show(): void
    {
        $division = Division::factory()->create(['logo' => null]);

        $this->assertSame(asset('images/logo-tron.png'), $division->getLogoPath());
    }
}
