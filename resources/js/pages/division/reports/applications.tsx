import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { ThemedBarChart } from '@/components/charts';
import { QuestionBreakdown, type ResponseEntry } from '@/components/reports/question-breakdown';
import { DateRangeFilter } from '@/components/reports/date-range-filter';
import { ReportShell } from '@/components/reports/report-shell';
import { StatTiles } from '@/components/reports/stat-tiles';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface Application {
    id: number;
    submittedAt: string;
    outcome: string;
    daysOpen: number;
    member: { name: string; url: string } | null;
    responses: ResponseEntry[];
}

interface ApplicationsProps {
    division: { name: string; slug: string };
    range: { start: string; end: string };
    stats: { total: number; recruited: number; recruitedPercent: number; notRecruited: number; averageDays: number | null };
    series: Array<Record<string, number | string>>;
    outcomes: Array<{ value: string; label: string }>;
    applications: Application[];
}

export default function ApplicationsReport({ division, range, stats, series, outcomes, applications }: ApplicationsProps) {
    const [outcome, setOutcome] = useState('');
    const [search, setSearch] = useState('');

    const matches = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return applications.filter(
            (a) =>
                (!outcome || a.outcome === outcome) &&
                (!needle || [a.member?.name, ...a.responses.map((r) => r.value)].some((v) => v?.toLowerCase().includes(needle))),
        );
    }, [applications, outcome, search]);

    return (
        <ReportShell divisionName={division.name} divisionSlug={division.slug} title="Applications" active="applications">
            <Head title={`Applications · ${division.name}`} />

            <p className="text-sm text-muted-foreground">Only applications closed on or after January 1, 2027 are included.</p>

            <StatTiles
                stats={[
                    { value: stats.total, label: 'Closed applications' },
                    { value: stats.recruited, label: 'Recruited', tone: 'success', note: `${stats.recruitedPercent}% of applications` },
                    { value: stats.notRecruited, label: 'Not recruited', tone: 'warning' },
                    {
                        value: stats.averageDays ?? '—',
                        unit: stats.averageDays === null ? undefined : 'days',
                        label: 'Average wait to recruit',
                        tone: 'info',
                    },
                ]}
            />

            <DateRangeFilter start={range.start} end={range.end} baseUrl={`/divisions/${division.slug}/applications-report`} />

            <section>
                <div className="mb-3 flex flex-wrap items-center gap-2">
                    <h2 className="mr-auto text-sm font-semibold">
                        Responses by question <span className="numeric text-xs font-normal text-muted-foreground">{matches.length} applications</span>
                    </h2>
                    <div className="flex flex-wrap gap-1">
                        {[{ value: '', label: 'All' }, ...outcomes].map((o) => (
                            <Button
                                key={o.value}
                                type="button"
                                size="sm"
                                variant={outcome === o.value ? 'default' : 'outline'}
                                aria-pressed={outcome === o.value}
                                onClick={() => setOutcome(o.value)}
                            >
                                {o.label}
                            </Button>
                        ))}
                    </div>
                    <Input
                        type="search"
                        placeholder="Search answers"
                        aria-label="Search answers"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-56"
                    />
                </div>

                <QuestionBreakdown key={`${outcome}|${search}`} applications={matches} showRecruitRate={!outcome} />
            </section>

            <section>
                <h2 className="mb-3 text-sm font-semibold">Applications by month submitted</h2>
                <div className="rounded-md border border-border bg-card p-4">
                    <ThemedBarChart data={series} x="month" series={outcomes.map((o) => ({ key: o.value, label: o.label }))} height={280} stacked />
                </div>
            </section>
        </ReportShell>
    );
}
