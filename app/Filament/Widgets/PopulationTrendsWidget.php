<?php

namespace App\Filament\Widgets;

use Filament\Widgets\ChartWidget;

abstract class PopulationTrendsWidget extends ChartWidget
{
    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    public ?string $filter = '30';

    abstract protected function headingPrefix(): string;

    protected function populationLabel(): string
    {
        return 'Population';
    }

    protected function getFilters(): ?array
    {
        return [
            '30'  => '30 Days',
            '90'  => '90 Days',
            '365' => '1 Year',
        ];
    }

    public function getHeading(): string
    {
        $days  = $this->filter ?? '30';
        $label = match ($days) {
            '365'   => '1 Year',
            default => "{$days} Days",
        };

        return "{$this->headingPrefix()} (Last {$label})";
    }

    /**
     * @param  list<string>  $labels
     * @param  list<int|float|string|null>  $population
     * @param  list<int|float|string|null>  $weeklyVoice
     */
    protected function trendData(array $labels, array $population, array $weeklyVoice): array
    {
        return [
            'datasets' => [
                [
                    'label'           => $this->populationLabel(),
                    'data'            => $population,
                    'borderColor'     => '#3b82f6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                    'fill'            => true,
                    'tension'         => 0.3,
                ],
                [
                    'label'           => 'Weekly Voice',
                    'data'            => $weeklyVoice,
                    'borderColor'     => '#8b5cf6',
                    'backgroundColor' => 'rgba(139, 92, 246, 0.1)',
                    'fill'            => true,
                    'tension'         => 0.3,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display'  => true,
                    'position' => 'bottom',
                ],
            ],
        ];
    }
}
