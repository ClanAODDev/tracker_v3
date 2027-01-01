<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class ApplicationResponses
{
    public static function from(?array $responses): Collection
    {
        return collect($responses)->values()->map(function (array $response) {
            $values = collect(Arr::wrap($response['value'] ?? null))
                ->map(fn ($value) => trim((string) $value))
                ->filter(fn (string $value) => $value !== '')
                ->values();

            return [
                'label'  => $response['label'] ?? 'Unknown',
                'value'  => $values->implode(', '),
                'values' => $values,
                'other'  => $response['other'] ?? null,
            ];
        });
    }

    public static function forDisplay(?array $responses): Collection
    {
        return self::from($responses)->map(fn (array $response) => [
            'label' => $response['label'],
            'value' => $response['value'] === '' ? '—' : $response['value'],
        ]);
    }
}
