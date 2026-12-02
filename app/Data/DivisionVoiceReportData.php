<?php

namespace App\Data;

use App\Models\Division;
use App\Models\Member;
use Illuminate\Support\Collection;

class DivisionVoiceReportData
{
    private const string NO_FORUM_DIVISION = 'no_forum_division';

    private readonly Collection $discordIssues;

    private readonly array $stats;

    public function __construct(private readonly Division $division)
    {
        $this->discordIssues = $division->members()
            ->voiceIssues()
            ->with('unit.parent')
            ->orderByRaw('forum_division_missing_since is null')
            ->orderBy('last_voice_status')
            ->orderBy('name')
            ->get();

        $groupedByStatus = $this->discordIssues->groupBy(fn (Member $member) => self::status($member));

        $this->stats = [
            'total'           => $this->discordIssues->count(),
            'noForumDivision' => $groupedByStatus->get(self::NO_FORUM_DIVISION)?->count() ?? 0,
            'disconnected'    => $groupedByStatus->get('disconnected')?->count() ?? 0,
            'neverConnected'  => $groupedByStatus->get('never_connected')?->count() ?? 0,
            'neverConfigured' => $groupedByStatus->get('never_configured')?->count() ?? 0,
        ];
    }

    private static function status(Member $member): string
    {
        return $member->forum_division_missing_since ? self::NO_FORUM_DIVISION : $member->last_voice_status->value;
    }

    public static function for(Division $division): self
    {
        return new self($division);
    }

    public function toArray(): array
    {
        return [
            'division' => [
                'name'          => $this->division->name,
                'slug'          => $this->division->slug,
                'topLevelLabel' => $this->division->topLevelLabel(),
                'hasUnits'      => ! $this->division->isFlat(),
            ],
            'stats'   => $this->stats,
            'members' => $this->discordIssues->map(fn (Member $member) => [
                'rankName'    => $member->present()->rankName,
                'status'      => self::status($member),
                'statusLabel' => $member->forum_division_missing_since ? 'No forum division' : $member->last_voice_status->getLabel(),
                'platoon'     => $member->platoonUnit()?->name,
                'discord'     => $member->discord,
                'lastActive'  => $member->present()->lastActive('last_voice_activity'),
                'url'         => route('member', $member->getUrlParams()),
                'forumUrl'    => doForumFunction([$member->clan_id], 'forumProfile'),
            ])->values(),
        ];
    }
}
