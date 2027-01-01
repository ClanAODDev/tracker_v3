import { Head } from '@inertiajs/react';
import { ExternalLink, Search } from 'lucide-react';

import { CsvButton } from '@/components/reports/csv-button';
import { ReportShell } from '@/components/reports/report-shell';
import { StatTiles } from '@/components/reports/stat-tiles';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';

interface VoiceProps {
    division: { name: string; slug: string; topLevelLabel: string; hasUnits: boolean };
    stats: { total: number; noForumDivision: number; disconnected: number; neverConnected: number; neverConfigured: number };
    members: Array<{
        rankName: string;
        status: string;
        statusLabel: string;
        platoon: string | null;
        discord: string | null;
        lastActive: string;
        url: string;
        forumUrl: string;
    }>;
}

const STATUS_TONE: Record<string, string> = {
    no_forum_division: 'text-destructive',
    disconnected: 'text-destructive',
    never_connected: 'text-muted-foreground',
    never_configured: 'text-warning',
};

export default function VoiceReport({ division, stats, members }: VoiceProps) {
    return (
        <ReportShell divisionName={division.name} divisionSlug={division.slug} title="Voice comms issues" active="voice">
            <Head title={`Voice · ${division.name}`} />

            <StatTiles
                stats={[
                    { value: stats.total, label: 'Total issues', tone: 'primary' },
                    ...(stats.noForumDivision > 0 ? [{ value: stats.noForumDivision, label: 'No forum division', tone: 'danger' as const }] : []),
                    { value: stats.disconnected, label: 'Disconnected', tone: 'danger' },
                    { value: stats.neverConnected, label: 'Never connected', tone: 'muted' },
                    { value: stats.neverConfigured, label: 'Never configured', tone: 'warning' },
                ]}
            />

            {stats.noForumDivision > 0 && (
                <p className="rounded-md border border-destructive/40 bg-destructive/10 p-3 text-sm">
                    The forum lists {stats.noForumDivision === 1 ? '1 member' : `${stats.noForumDivision} members`} below in no division, so their
                    voice activity and other forum details stop updating here. Ask a forum administrator to set their division.
                </p>
            )}

            {members.length === 0 ? (
                <p className="rounded-md border border-border bg-card p-6 text-center text-sm text-muted-foreground">
                    All members in {division.name} have properly configured Discord.
                </p>
            ) : (
                <section className="space-y-3">
                    <div className="flex justify-end">
                        <CsvButton
                            filename={`${division.slug}-voice-issues`}
                            headers={['Member', 'Status', ...(division.hasUnits ? [division.topLevelLabel] : []), 'Discord', 'Last activity']}
                            rows={() =>
                                members.map((m) => [m.rankName, m.statusLabel, ...(division.hasUnits ? [m.platoon] : []), m.discord, m.lastActive])
                            }
                        />
                    </div>
                    <div className="overflow-x-auto rounded-md border border-border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Member</TableHead>
                                    <TableHead>Status</TableHead>
                                    {division.hasUnits && <TableHead>{division.topLevelLabel}</TableHead>}
                                    <TableHead>Discord</TableHead>
                                    <TableHead>Last activity</TableHead>
                                    <TableHead className="text-right">Forum</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {members.map((member, i) => (
                                    <TableRow key={i}>
                                        <TableCell>
                                            <a href={member.url} className="flex items-center gap-1.5 font-medium hover:text-primary">
                                                <Search className="size-3 text-muted-foreground" />
                                                {member.rankName}
                                            </a>
                                        </TableCell>
                                        <TableCell className={cn('text-sm', STATUS_TONE[member.status])}>{member.statusLabel}</TableCell>
                                        {division.hasUnits && <TableCell className="text-muted-foreground">{member.platoon ?? '—'}</TableCell>}
                                        <TableCell className="numeric text-muted-foreground">{member.discord ?? '—'}</TableCell>
                                        <TableCell className="text-muted-foreground">{member.lastActive}</TableCell>
                                        <TableCell className="text-right">
                                            <a
                                                href={member.forumUrl}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex text-muted-foreground hover:text-foreground"
                                            >
                                                <ExternalLink className="size-4" />
                                            </a>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </section>
            )}
        </ReportShell>
    );
}
