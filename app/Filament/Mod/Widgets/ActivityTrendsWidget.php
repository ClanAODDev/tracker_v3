<?php

namespace App\Filament\Mod\Widgets;

use App\Filament\Widgets\PopulationTrendsWidget;
use App\Models\Census;
use App\Models\Division;

class ActivityTrendsWidget extends PopulationTrendsWidget
{
    protected static ?int $sort = 2;

    protected function headingPrefix(): string
    {
        return 'Activity Trends';
    }

    protected function getData(): array
    {
        $division = $this->getDivision();

        if (! $division) {
            return [
                'datasets' => [],
                'labels'   => [],
            ];
        }

        $days = (int) ($this->filter ?? 30);

        $censuses = Census::where('division_id', $division->id)
            ->latest('created_at')
            ->take($days)
            ->get()
            ->reverse()
            ->values();

        return $this->trendData(
            labels: $censuses->map(fn ($c) => $c->created_at->format('M j'))->toArray(),
            population: $censuses->pluck('count')->toArray(),
            weeklyVoice: $censuses->pluck('weekly_voice_count')->toArray(),
        );
    }

    protected function getDivision(): ?Division
    {
        return auth()->user()?->division;
    }
}
