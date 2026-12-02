<?php

namespace App\Providers\Filament;

use BinaryBuilds\FilamentFailedJobs\FilamentFailedJobsPlugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

class AdminPanelProvider extends BasePanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->configurePanel(
            $panel,
            id: 'admin',
            path: 'admin',
            brandName: 'Admin',
            favicon: 'images/logo-tron.svg',
            primaryColor: '#e11d2e',
            directory: 'Admin',
            plugins: [FilamentFailedJobsPlugin::make()->navigationGroup('Admin')],
        )
            ->default()
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.admin.image-preview-modal'),
            );
    }
}
