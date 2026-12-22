import { pluralize } from '@/lib/format';
import { Head } from '@inertiajs/react';
import { Headset, History, Plus, Settings, Shield, Star, TriangleAlert, UserPlus, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { ThemedLineChart } from '@/components/charts';
import { CountUp } from '@/components/count-up';
import { ApplicationsModal } from '@/components/division/applications-modal';
import { LeaderAvatar } from '@/components/division/leader-avatar';
import { OrganizeBanner, dropZoneProps, useOrganize, type OrganizeMember } from '@/components/division/organize';
import { PlatoonCard, type Platoon } from '@/components/division/platoon-card';
import { NoSquadModal, noLevelFromKey } from '@/components/division/no-squad-modal';
import { CreateUnitDialog } from '@/components/division/create-unit';
import { RecentActivityModal, type RecentActivityGroup } from '@/components/division/recent-activity-modal';
import { SetupChecklist, type SetupStep } from '@/components/division/setup-checklist';
import { TileLink } from '@/components/division/tile-link';
import { DivisionToolbar, type DivisionTool } from '@/components/division/division-toolbar';
import { PendingActionIcon } from '@/components/dashboard/pending-action-icon';
import { SectionTitle } from '@/components/section';
import { StatCard } from '@/components/stat-card';
import { MemberTable } from '@/components/members/member-table';
import type { BulkConfig, MemberFieldDefinition, MemberListDivision, MemberRow } from '@/components/members/types';
import { Button } from '@/components/ui/button';
import { postJson } from '@/lib/api';
import { toneSurface } from '@/lib/tone';
import { voiceTone } from '@/lib/voice-tone';
import { cn } from '@/lib/utils';
import AppLayout from '@/layouts/AppLayout';
import type { MemberCard } from '@/types';

interface DivisionShowProps {
    division: {
        name: string;
        slug: string;
        logo: string | null;
        hasUnits: boolean;
        topLevelLabel: string;
        childLabelPlural: string;
        isShutdown: boolean;
        shutdownAt: string | null;
        shutdownPending: boolean;
        applicationRequired: boolean;
        applicationsUrl: string;
        canDeleteApplications: boolean;
        canRecruit: boolean;
        canCreatePlatoon: boolean;
        createUnitUrl: string | null;
        canManageUnassigned: boolean;
        editUrl: string;
        leadershipUrl: string | null;
        notificationsUrl: string | null;
        hasChatAlerts: boolean;
        recruitUrl: string;
        unassignedToSquadUrl: string;
    };
    stats: {
        memberCount: number;
        voiceActiveCount: number;
        voiceRate: number;
        recruitsThisMonth: number;
        activityThresholdDays: number;
    };
    census: {
        labels: string[];
        population: number[];
        voiceActive: number[];
        previous: { count: number; date: string } | null;
    };
    leaders: MemberCard[];
    platoons: Platoon[];
    anniversaries: Array<{
        name: string;
        guid: string;
        profileUrl: string;
        rankAbbr: string | null;
        years: number;
        hasTenureAward: boolean;
        trophy: { color: string; title: string } | null;
    }>;
    toolbar: DivisionTool[];
    pendingActions: Array<{ key: string; count: number; url: string; icon: string; label: string; style: string }>;
    recentActivityCount: number;
    recentActivity: RecentActivityGroup[];
    canViewAllActivity: boolean;
    allActivityUrl: string;
    organize: { canOrganize: boolean; members: OrganizeMember[] };
    pendingApplicationCount: number;
    memberList?: {
        division: MemberListDivision;
        members: MemberRow[];
        assignmentDepth: number;
        tagFilter: Array<{ id: number; name: string; count: number }>;
        memberFields: MemberFieldDefinition[];
        bulk: BulkConfig;
    };
}

export default function DivisionShow({
    division: d,
    stats,
    census,
    leaders,
    platoons,
    anniversaries,
    toolbar,
    pendingActions,
    recentActivityCount,
    recentActivity,
    canViewAllActivity,
    allActivityUrl,
    organize: organizeProps,
    memberList,
}: DivisionShowProps) {
    const populationTrend = census.population.slice(-8);
    const voiceRateTrend = census.voiceActive.slice(-8).map((v, i) => {
        const pop = populationTrend[i] ?? 1;
        return pop > 0 ? Math.round((v / pop) * 100) : 0;
    });
    const prev = census.previous;
    const memberDelta = prev && prev.count && stats.memberCount ? Math.round((1 - prev.count / stats.memberCount) * 1000) / 10 : 0;

    const [createUnitOpen, setCreateUnitOpen] = useState(false);
    const hasMembers = stats.memberCount > 0;
    const hasCensusHistory = census.population.filter((count) => count > 0).length >= 2;
    const setupSteps: SetupStep[] = [
        {
            key: 'leadership',
            label: 'Assign division leadership',
            done: leaders.length > 0,
            hint: 'Clan leadership assigns the CO and XOs.',
            action: d.leadershipUrl ? { label: 'Assign leadership', href: d.leadershipUrl } : undefined,
        },
        ...(d.hasUnits
            ? [
                  {
                      key: 'platoon',
                      label: `Create the first ${d.topLevelLabel.toLowerCase()}`,
                      done: platoons.length > 0,
                      hint: `Recruits are assigned to a ${d.topLevelLabel.toLowerCase()} when they join.`,
                      action: d.createUnitUrl ? { label: `Create ${d.topLevelLabel}`, onClick: () => setCreateUnitOpen(true) } : undefined,
                  },
              ]
            : []),
        {
            key: 'notifications',
            label: 'Configure Discord notifications',
            done: d.hasChatAlerts,
            hint: 'Choose which events post to the officer and member channels.',
            action: d.notificationsUrl ? { label: 'Set up notifications', href: d.notificationsUrl } : undefined,
        },
        {
            key: 'recruit',
            label: 'Add the first recruit',
            done: hasMembers,
            hint: 'Member counts, voice activity and reports fill in as people join.',
            action: d.canRecruit && !d.isShutdown ? { label: 'Add recruit', href: d.recruitUrl } : undefined,
        },
    ];
    const showSetup = !d.isShutdown && !hasCensusHistory && setupSteps.some((step) => !step.done);

    const censusData = census.labels.map((label, i) => ({
        label,
        Members: census.population[i],
        'Voice active': census.voiceActive[i],
    }));

    const [applicationsOpen, setApplicationsOpen] = useState(false);
    const [initialAppId, setInitialAppId] = useState<number | null>(null);
    const [activityOpen, setActivityOpen] = useState(false);
    const [noLevel, setNoLevel] = useState<{ level: number; label: string } | null>(null);
    const [noLevelShown, setNoLevelShown] = useState({ level: 2, label: 'Squad' });
    const openNoLevel = (level: number, actionLabel: string) => {
        const next = { level, label: actionLabel.replace(/^No /, '') };
        setNoLevelShown(next);
        setNoLevel(next);
    };

    const [platoonList, setPlatoonList] = useState(platoons);
    const [dropHoverId, setDropHoverId] = useState<number | null>(null);
    const platoonsRef = useRef<HTMLElement>(null);

    useEffect(() => setPlatoonList(platoons), [platoons]);

    const autoOrganize = typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('organize') === '1';

    const organize = useOrganize({
        members: organizeProps.members,
        autoOpen: autoOrganize,
        assign: async (memberId, platoonId) => {
            await postJson(`/members/${memberId}/assign-platoon`, { platoon_id: platoonId });
            setPlatoonList((prev) => prev.map((p) => (p.id === platoonId ? { ...p, memberCount: p.memberCount + 1 } : p)));
        },
    });

    useEffect(() => {
        if (autoOrganize) platoonsRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, [autoOrganize]);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.has('applications') || params.has('application')) {
            const id = params.get('application');
            setInitialAppId(id ? Number(id) : null);
            setApplicationsOpen(true);
        }
    }, []);

    return (
        <AppLayout
            header={{
                christmasWreath: true,
                eyebrow: 'Division',
                title: d.name,
                breadcrumbs: [{ label: 'Divisions' }, { label: d.name }],
                actions: (
                    <Button variant="outline" size="sm" asChild>
                        <a href={d.editUrl}>
                            <Settings /> Edit
                        </a>
                    </Button>
                ),
            }}
        >
            <Head title={d.name} />

            <div className="tron-stagger space-y-8">
                {d.shutdownAt && (
                    <div className="flex items-center gap-2 rounded-md border border-destructive/40 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive">
                        <TriangleAlert className="size-4 shrink-0" />
                        {d.shutdownPending
                            ? `This division is scheduled to shut down on ${d.shutdownAt}.`
                            : `This division was shut down on ${d.shutdownAt}.`}
                    </div>
                )}

                {/* Tools */}
                <DivisionToolbar
                    tools={toolbar}
                    overrides={{
                        applications: () => {
                            setInitialAppId(null);
                            setApplicationsOpen(true);
                        },
                    }}
                />

                {/* Pending actions */}
                {pendingActions.length > 0 && (
                    <div className="flex flex-wrap gap-2">
                        {pendingActions.map((action) => {
                            const inner = (
                                <>
                                    <PendingActionIcon icon={action.icon} className="size-4 text-muted-foreground" />
                                    <span className="numeric font-semibold">{action.count}</span>
                                    <span className="text-muted-foreground">
                                        {action.label}
                                        {action.count === 1 ? '' : 's'}
                                    </span>
                                </>
                            );
                            const opensOrganize = action.key === 'unassigned-members' && organizeProps.canOrganize;
                            const noLevelTarget = noLevelFromKey(action.key);
                            const opensNoSquadModal = noLevelTarget !== null;
                            const opensApplicationsModal = action.key === 'pending-applications';
                            const onClick = opensOrganize
                                ? () => {
                                      organize.setOrganizing(true);
                                      platoonsRef.current?.scrollIntoView({
                                          behavior: 'smooth',
                                          block: 'start',
                                      });
                                  }
                                : opensNoSquadModal
                                  ? () => openNoLevel(noLevelTarget, action.label)
                                  : opensApplicationsModal
                                    ? () => {
                                          setInitialAppId(null);
                                          setApplicationsOpen(true);
                                      }
                                    : undefined;
                            return (
                                <TileLink key={action.key} href={onClick ? undefined : action.url} onClick={onClick} tint={toneSurface(action.style)}>
                                    {inner}
                                </TileLink>
                            );
                        })}
                    </div>
                )}

                {showSetup && <SetupChecklist steps={setupSteps} />}

                {/* Quick stats */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <StatCard
                        align="center"
                        icon={<Users className="size-5" />}
                        value={<CountUp value={stats.memberCount} />}
                        label="Total members"
                        trend={populationTrend}
                        delta={
                            memberDelta !== 0 ? (
                                <span className={cn('text-xs', memberDelta < 0 ? 'text-destructive' : 'text-success')}>
                                    {memberDelta > 0 ? '+' : ''}
                                    {memberDelta}%
                                </span>
                            ) : undefined
                        }
                    />
                    <StatCard
                        align="center"
                        icon={<Headset className={cn('size-5', hasMembers && voiceTone(stats.voiceRate))} />}
                        value={<CountUp value={stats.voiceActiveCount} />}
                        label="Voice active"
                        sub={<span className="text-muted-foreground">({stats.activityThresholdDays}d)</span>}
                        trend={voiceRateTrend}
                        delta={hasMembers ? <span className={cn('text-xs', voiceTone(stats.voiceRate))}>{stats.voiceRate}%</span> : undefined}
                    />
                    <StatCard
                        align="center"
                        icon={<UserPlus className="size-5 text-success" />}
                        value={<CountUp value={stats.recruitsThisMonth} />}
                        label="Recruits"
                        sub={<span className="text-muted-foreground">this month</span>}
                    />
                    {recentActivityCount > 0 && (
                        <StatCard
                            align="center"
                            icon={<History className="size-5 text-primary" />}
                            value={<CountUp value={recentActivityCount} />}
                            label="Recent actions"
                            onClick={recentActivity.length > 0 ? () => setActivityOpen(true) : undefined}
                        />
                    )}
                </div>

                {/* Census chart */}
                <section>
                    <div className="mb-3 flex items-baseline gap-3">
                        <h2 className="text-sm font-semibold">Population trend</h2>
                        {prev && (
                            <span className="text-xs text-muted-foreground">
                                prev. {prev.count} members · {prev.date}
                            </span>
                        )}
                    </div>
                    {hasCensusHistory ? (
                        <div className="rounded-md border border-border bg-card p-4">
                            <ThemedLineChart
                                data={censusData}
                                x="label"
                                series={[
                                    { key: 'Members', label: 'Members' },
                                    { key: 'Voice active', label: 'Voice active' },
                                ]}
                                height={260}
                            />
                        </div>
                    ) : (
                        <p className="rounded-md border border-dashed border-border p-4 text-sm text-muted-foreground">
                            The weekly census records this division's population. The trend appears once it has two snapshots with members.
                        </p>
                    )}
                </section>

                {/* Leadership */}
                {!(showSetup && leaders.length === 0) && (
                    <section>
                        <SectionTitle>Leadership</SectionTitle>
                        {leaders.length === 0 ? (
                            <div className="flex flex-wrap items-center gap-3 rounded-md border border-dashed border-border p-4 text-sm">
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">No leadership assigned</p>
                                    <p className="text-muted-foreground">Clan leadership assigns the CO and XOs.</p>
                                </div>
                                {d.leadershipUrl && (
                                    <Button size="xs" variant="outline" asChild>
                                        <a href={d.leadershipUrl}>Assign leadership</a>
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
                                {leaders.map((leader) => (
                                    <a
                                        key={leader.profileUrl}
                                        href={leader.profileUrl}
                                        className="flex items-center gap-3 rounded-md border border-destructive/30 bg-card p-4 transition-colors hover:border-destructive/50"
                                    >
                                        <LeaderAvatar leader={leader} size="md" />
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">{leader.rankName}</p>
                                            <p className="text-xs text-muted-foreground">{leader.position}</p>
                                        </div>
                                        <Shield className="ml-auto size-4 text-muted-foreground" />
                                    </a>
                                ))}
                            </div>
                        )}
                    </section>
                )}

                {/* Milestones */}
                {anniversaries.length > 0 && (
                    <section>
                        <SectionTitle>Milestones</SectionTitle>
                        <div className="flex flex-wrap gap-2">
                            {anniversaries.map((a) => (
                                <TileLink
                                    key={a.guid}
                                    href={a.profileUrl}
                                    hover={false}
                                    tint={cn(a.trophy ? 'border-primary/30 bg-primary/5' : 'border-border', !a.hasTenureAward && 'border-warning/40')}
                                >
                                    <Star className="size-3.5" style={a.trophy ? { color: a.trophy.color } : undefined} />
                                    <span>
                                        {a.rankAbbr} {a.name}
                                    </span>
                                    <span className="numeric text-xs text-muted-foreground">{a.years}yr</span>
                                    {!a.hasTenureAward && <TriangleAlert className="size-3 text-warning" aria-label="Tenure award not granted" />}
                                </TileLink>
                            ))}
                        </div>
                    </section>
                )}

                {/* Platoons */}
                {d.hasUnits && (
                    <section ref={platoonsRef}>
                        <SectionTitle
                            action={
                                d.createUnitUrl ? (
                                    <Button variant="ghost" size="sm" onClick={() => setCreateUnitOpen(true)}>
                                        <Plus /> New {d.topLevelLabel}
                                    </Button>
                                ) : undefined
                            }
                        >
                            {pluralize(d.topLevelLabel)}
                        </SectionTitle>

                        {organizeProps.canOrganize && (
                            <OrganizeBanner
                                members={organize.members}
                                unitLabel={d.topLevelLabel}
                                organizing={organize.organizing}
                                onToggle={() => organize.setOrganizing((v) => !v)}
                                onDragStart={organize.onDragStart}
                                onDragEnd={organize.onDragEnd}
                                draggingId={organize.draggingId}
                            />
                        )}

                        {platoonList.length === 0 ? (
                            <div className="flex flex-wrap items-center gap-3 rounded-md border border-dashed border-border p-4 text-sm text-muted-foreground">
                                <p className="min-w-0 flex-1">
                                    No {pluralize(d.topLevelLabel).toLowerCase()} yet.
                                    {d.createUnitUrl && ` Create one to start assigning recruits.`}
                                </p>
                                {d.createUnitUrl && (
                                    <Button size="xs" variant="outline" onClick={() => setCreateUnitOpen(true)}>
                                        <Plus /> New {d.topLevelLabel}
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className="grid gap-3 lg:grid-cols-2">
                                {platoonList.map((platoon, i) => (
                                    <PlatoonCard
                                        key={platoon.id}
                                        index={i}
                                        childLabelPlural={d.childLabelPlural}
                                        platoon={platoon}
                                        organizing={organize.organizing}
                                        isHover={dropHoverId === platoon.id}
                                        {...dropZoneProps({
                                            organizing: organize.organizing,
                                            targetId: platoon.id,
                                            setHoverId: setDropHoverId,
                                            onDrop: organize.drop,
                                        })}
                                    />
                                ))}
                            </div>
                        )}
                    </section>
                )}

                {memberList && (
                    <section>
                        <SectionTitle>Members</SectionTitle>
                        <MemberTable
                            rows={memberList.members}
                            division={memberList.division}
                            assignmentDepth={memberList.assignmentDepth}
                            bulk={memberList.bulk}
                            tagFilter={memberList.tagFilter}
                            memberFields={memberList.memberFields}
                            storageKey={`member-table:division-home:${d.slug}`}
                        />
                    </section>
                )}
            </div>

            {d.applicationRequired && d.canRecruit && (
                <ApplicationsModal
                    url={d.applicationsUrl}
                    canDelete={d.canDeleteApplications}
                    open={applicationsOpen}
                    onOpenChange={setApplicationsOpen}
                    initialApplicationId={initialAppId}
                />
            )}

            <RecentActivityModal
                open={activityOpen}
                onOpenChange={setActivityOpen}
                groups={recentActivity}
                canViewAll={canViewAllActivity}
                allActivityUrl={allActivityUrl}
            />

            {d.canManageUnassigned && (
                <NoSquadModal
                    url={d.unassignedToSquadUrl}
                    level={noLevelShown.level}
                    label={noLevelShown.label}
                    open={noLevel !== null}
                    onOpenChange={(open) => !open && setNoLevel(null)}
                />
            )}

            {d.createUnitUrl && (
                <CreateUnitDialog url={d.createUnitUrl} label={d.topLevelLabel} open={createUnitOpen} onOpenChange={setCreateUnitOpen} />
            )}
        </AppLayout>
    );
}
