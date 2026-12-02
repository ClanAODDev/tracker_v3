<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Widgets\PopulationTrendsWidget;
use App\Models\Census;
use App\Models\Division;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ClanActivityTrendsWidget extends PopulationTrendsWidget
{
    protected static ?int $sort = 3;

    protected function headingPrefix(): string
    {
        return 'Clan Activity Trends';
    }

    protected function populationLabel(): string
    {
        return 'Total Population';
    }

    protected function getData(): array
    {
        $activeDivisionIds = Division::whereHas('members')->modelKeys();
        $days              = (int) ($this->filter ?? 30);

        $trends = Census::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('SUM(count) as total_population'),
            DB::raw('SUM(weekly_voice_count) as total_voice')
        )
            ->whereIn('division_id', $activeDivisionIds)
            ->groupBy('date')
            ->orderByDesc('date')
            ->take($days)
            ->get()
            ->reverse()
            ->values();

        return $this->trendData(
            labels: $trends->map(fn ($t) => Carbon::parse($t->date)->format('M j'))->toArray(),
            population: $trends->pluck('total_population')->toArray(),
            weeklyVoice: $trends->pluck('total_voice')->toArray(),
        );
    }
}
