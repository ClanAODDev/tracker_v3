<?php

namespace App\Providers\Filament;

use Filament\Panel;

class ModPanelProvider extends BasePanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->configurePanel(
            $panel,
            id: 'mod',
            path: 'operations',
            brandName: 'Operations',
            favicon: 'images/logo-tron-green.svg',
            primaryColor: '#0a8509',
            directory: 'Mod',
        );
    }
}
