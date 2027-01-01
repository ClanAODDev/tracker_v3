<?php

namespace App\Data;

use App\Enums\ApplicationOutcome;
use App\Models\ArchivedDivisionApplication;
use App\Models\Division;
use App\Support\ApplicationResponses;
use App\Support\DateRangeRequest;
use App\Support\MemberCard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DivisionApplicationsReportData
{
    private readonly CarbonImmutable $start;

    private readonly CarbonImmutable $end;

    public function __construct(private readonly Division $division)
    {
        [$start, $end] = DateRangeRequest::parse(
            now()->subMonthsNoOverflow(11)->startOfMonth(),
            now()->endOfMonth(),
        );

        $this->start = $start->toImmutable();
        $this->end   = $end->toImmutable();
    }

    public static function for(Division $division): self
    {
        return new self($division);
    }

    public function toArray(): array
    {
        $applications = ArchivedDivisionApplication::query()
            ->where('division_id', $this->division->id)
            ->whereBetween('submitted_at', [$this->start, $this->end])
            ->with('member:id,guid,name,rank')
            ->latest('submitted_at')
            ->get();

        return [
            'division' => ['name' => $this->division->name, 'slug' => $this->division->slug],
            'range'    => ['start' => $this->start->toDateString(), 'end' => $this->end->toDateString()],
            'stats'    => $this->stats($applications),
            'series'   => $this->monthlySeries($applications),
            'outcomes' => array_map(fn (ApplicationOutcome $outcome) => [
                'value' => $outcome->value,
                'label' => $outcome->label(),
            ], ApplicationOutcome::cases()),
            'applications' => $applications->map(fn (ArchivedDivisionApplication $application) => [
                'id'          => $application->id,
                'submittedAt' => $application->submitted_at->toDateString(),
                'outcome'     => $application->outcome->value,
                'daysOpen'    => round($application->daysOpen(), 1),
                'member'      => $application->member ? MemberCard::ref($application->member) : null,
                'responses'   => $this->responses($application->responses),
            ])->values(),
        ];
    }

    private function responses(?array $responses): Collection
    {
        return ApplicationResponses::from($responses)->map(fn (array $response) => [
            ...$response,
            'label'  => $this->plainText($response['label']),
            'values' => $response['other']
                ? $response['values']->map(fn (string $value) => $value === "Other: {$response['other']}" ? 'Other' : $value)
                : $response['values'],
        ]);
    }

    private function plainText(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    private function stats(Collection $applications): array
    {
        $recruited = $applications->where('outcome', ApplicationOutcome::Recruited);

        return [
            'total'            => $applications->count(),
            'recruited'        => $recruited->count(),
            'recruitedPercent' => $applications->isEmpty() ? 0 : (int) round($recruited->count() / $applications->count() * 100),
            'notRecruited'     => $applications->count() - $recruited->count(),
            'averageDays'      => $recruited->isEmpty()
                ? null
                : round($recruited->avg(fn (ArchivedDivisionApplication $a) => $a->daysOpen()), 1),
        ];
    }

    private function monthlySeries(Collection $applications): array
    {
        $byMonth = $applications->groupBy(fn (ArchivedDivisionApplication $a) => $a->submitted_at->format('Y-m'));
        $series  = [];

        for ($month = $this->start->startOfMonth(); $month <= $this->end; $month = $month->addMonth()) {
            $entries = $byMonth->get($month->format('Y-m'), collect());
            $row     = ['month' => $month->format('M y')];

            foreach (ApplicationOutcome::cases() as $outcome) {
                $row[$outcome->value] = $entries->where('outcome', $outcome)->count();
            }

            $series[] = $row;
        }

        return $series;
    }
}
