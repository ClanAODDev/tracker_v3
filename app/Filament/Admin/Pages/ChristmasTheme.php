<?php

namespace App\Filament\Admin\Pages;

use App\Enums\Ability;
use App\Models\SiteSetting;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use UnitEnum;

class ChristmasTheme extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-gift';

    protected static string|UnitEnum|null $navigationGroup = 'Themes';

    protected static ?string $navigationLabel = 'Christmas';

    protected static ?string $title = 'Christmas theme';

    protected string $view = 'filament.admin.pages.christmas-theme';

    public bool $enabled = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::ManageChristmasTheme) ?? false;
    }

    public function mount(): void
    {
        $this->enabled = SiteSetting::christmasThemeEnabled();
    }

    public function updatedEnabled(bool $enabled): void
    {
        SiteSetting::put(SiteSetting::CHRISTMAS_THEME, $enabled);

        Notification::make()->success()->title('Christmas theme ' . ($enabled ? 'turned on' : 'turned off'))->send();
    }
}
