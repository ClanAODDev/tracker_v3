<?php

namespace App\Data;

use App\Enums\Ability;
use App\Enums\ActivityType;
use App\Filament\Admin\Resources\DivisionResource as AdminDivisionResource;
use App\Filament\Mod\Resources\DivisionResource as ModDivisionResource;
use App\Models\Division;
use App\Models\Member;
use App\Models\Unit;
use App\Models\User;
use App\Support\DivisionToolbar;
use App\Support\MemberCard;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;

readonly class DivisionShowData
{
    public function __construct(
        public Division $division,
        public DivisionStatsData $stats,
        public CensusChartData $chartData,
        public Collection $platoons,
        public Collection $divisionLeaders,
        public Collection $divisionAnniversaries,
        public ?object $previousCensus,
        public PendingActionsData $pendingActions,
        public Collection $recentActivity,
        public int $pendingApplicationCount,
    ) {}

    public function toArray(): array
    {
        $user     = auth()->user();
        $division = $this->division;

        return [
            'division' => [
                'name'                  => $division->name,
                'slug'                  => $division->slug,
                'abbr'                  => $division->abbreviation,
                'logo'                  => $division->getLogoPath(),
                'hasUnits'              => ! $division->isFlat(),
                'topLevelLabel'         => $division->topLevelLabel(),
                'childLabelPlural'      => $division->unitLevel(2)?->label_plural ?? 'Squads',
                'isShutdown'            => $division->isShutdown(),
                'shutdownAt'            => $division->shutdown_at?->toFormattedDateString(),
                'shutdownPending'       => (bool) $division->shutdown_at?->isFuture(),
                'applicationRequired'   => (bool) $division->settings()->get('application_required', false),
                'applicationsUrl'       => url('/api/divisions/' . $division->slug . '/applications'),
                'canDeleteApplications' => $user->can(Ability::DeleteApplications),
                'canRecruit'            => $user->can('recruit', Member::class),
                'canCreatePlatoon'      => $user->can('create', [Unit::class, $division]),
                'createUnitUrl'         => ! $division->isFlat() && $user->can('create', [Unit::class, $division]) ? route('unit.store', $division) : null,
                'canManageUnassigned'   => $user->can('manageUnassigned', User::class),
                'editUrl'               => route('filament.mod.resources.divisions.edit', $division),
                'leadershipUrl'         => $this->leadershipUrl($user, $division),
                'notificationsUrl'      => $this->notificationsUrl($user, $division),
                'hasChatAlerts'         => collect($division->settings()->get('chat_alerts', []))->contains(fn ($channel) => in_array($channel, ['officers', 'members'], true)),
                'recruitUrl'            => route('recruiting.form', $division),
                'unassignedToSquadUrl'  => route('division.unassigned-to-squad', $division),
            ],
            'toolbar' => DivisionToolbar::for($division, $user),
            'stats'   => [
                'memberCount'           => $this->stats->memberCount,
                'voiceActiveCount'      => $this->stats->voiceActiveCount,
                'voiceRate'             => $this->stats->voiceRate,
                'recruitsThisMonth'     => $this->stats->recruitsThisMonth,
                'activityThresholdDays' => $this->stats->activityThresholdDays,
            ],
            'census' => [
                ...$this->chartData->toArray(),
                'previous' => $this->previousCensus
                    ? ['count' => $this->previousCensus->count, 'date' => $this->previousCensus->date]
                    : null,
            ],
            'leaders'  => $this->divisionLeaders->map(fn (Member $leader) => MemberCard::from($leader))->values(),
            'platoons' => $this->platoons->map(fn (Unit $platoon) => [
                'id'          => $platoon->id,
                'name'        => $platoon->name,
                'description' => $platoon->description,
                'logo'        => $platoon->logo,
                'url'         => $platoon->url($division),
                'memberCount' => (int) $platoon->members_count,
                'voiceRate'   => $platoon->members_count > 0
                    ? (int) round(($platoon->voice_active_count / $platoon->members_count) * 100)
                    : 0,
                'leader' => MemberCard::from($platoon->leader),
                'squads' => $platoon->children->map(fn (Unit $squad) => [
                    'id'          => $squad->id,
                    'name'        => $squad->name,
                    'memberCount' => (int) $squad->members_count,
                    'leader'      => MemberCard::from($squad->leader),
                ])->values(),
            ])->values(),
            'anniversaries' => $this->divisionAnniversaries->map(fn ($anniversary) => [
                'name'           => $anniversary->name,
                'guid'           => $anniversary->guid,
                'profileUrl'     => route('member', $anniversary->getUrlParams()),
                'rankAbbr'       => $anniversary->rank?->getAbbreviation(),
                'years'          => $anniversary->years_since_joined,
                'hasTenureAward' => $anniversary->has_tenure_award ?? true,
                'trophy'         => getAnniversaryTrophy($anniversary->years_since_joined),
            ])->values(),
            'pendingActions' => $this->pendingActions->divisionActions()->map(fn (PendingAction $action) => [
                'key'   => $action->key,
                'count' => $action->count,
                'url'   => $action->url,
                'icon'  => $action->icon,
                'label' => $action->label,
                'style' => $action->style,
            ])->values(),
            'recentActivityCount' => ! $user->can(Ability::ViewDivisionActivity)
                ? 0
                : $this->recentActivity->sum(fn ($group) => $group['events']->count()),
            'recentActivity' => ! $user->can(Ability::ViewDivisionActivity)
                ? []
                : $this->recentActivity->map(function (array $group) {
                    $type  = $group['type'];
                    $count = $group['events']->count();

                    return [
                        'icon'        => $type->feedIconName(),
                        'tone'        => $type->feedTone(),
                        'description' => $type->feedDescription($count),
                        'count'       => $count,
                        'timeAgo'     => $group['created_at']->diffForHumans(short: true),
                        'targets'     => $group['events']->map(function ($event) use ($type) {
                            $target = $event->subject
                                ? ['name' => $event->subject->name, 'url' => route('member', $event->subject->getUrlParams())]
                                : ['name' => 'Unknown', 'url' => null];

                            return $target + ['detail' => $type === ActivityType::STRUCTURE_MOVE
                                ? 'From ' . ($event->properties['from'] ?? 'Unassigned') . ' → To ' . ($event->properties['to'] ?? 'Unassigned')
                                : null];
                        })->values(),
                    ];
                })->values(),
            'canViewAllActivity' => $user->can(Ability::ViewAllActivity),
            'allActivityUrl'     => route('filament.mod.resources.activities.index'),
            'organize'           => [
                'canOrganize' => ! $division->isFlat() && $user->can('manageUnassigned', User::class),
                'members'     => $user->can('manageUnassigned', User::class)
                    ? $division->unassigned()->get()
                        ->map(fn (Member $member) => [
                            'id'   => $member->guid,
                            'name' => $member->present()->rankName(),
                        ])->values()
                    : [],
            ],
            'pendingApplicationCount' => $this->pendingApplicationCount,
        ];
    }

    private function leadershipUrl(User $user, Division $division): ?string
    {
        if (! $user->canAccessPanel(Filament::getPanel('admin')) || ! AdminDivisionResource::canEdit($division)) {
            return null;
        }

        return AdminDivisionResource::getUrl('edit', ['record' => $division], panel: 'admin') . '#leadership';
    }

    private function notificationsUrl(User $user, Division $division): ?string
    {
        if (! $user->canAccessPanel(Filament::getPanel('mod')) || ! ModDivisionResource::canEdit($division)) {
            return null;
        }

        return ModDivisionResource::getUrl('edit', ['record' => $division, 'tab' => 'notifications::data::tab'], panel: 'mod');
    }
}
