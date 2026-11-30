<?php

namespace App\Services;

use App\AOD\MemberSync\GetDivisionInfo;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberRequest;
use App\Notifications\Channel\NotifyDivisionMemberRemoved;
use App\Notifications\Channel\NotifyDivisionMissingForumDivision;
use Carbon\Carbon;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class MemberSyncService
{
    protected const FORUM_RANK_OFFSET = 2;

    protected const APPROVAL_GRACE_HOURS = 24;

    protected const SYNCABLE_FIELDS = [
        'allow_pm',
        'discord',
        'discord_id',
        'division_id',
        'join_date',
        'name',
        'posts',
        'privacy_flag',
        'last_voice_status',
        'rank',
        'last_activity',
        'last_voice_activity',
    ];

    protected Collection $divisionIds;

    protected ?Closure $onUpdate = null;

    protected ?Closure $onAdd = null;

    protected ?Closure $onRemove = null;

    protected array $stats = [
        'added'                => 0,
        'updated'              => 0,
        'removed'              => 0,
        'errors'               => 0,
        'missingForumDivision' => 0,
    ];

    protected ?string $lastError = null;

    /** @var list<Member> */
    protected array $newlyMissingForumDivision = [];

    public function __construct(
        protected ?GetDivisionInfo $divisionInfo = null
    ) {}

    public function onUpdate(callable $callback): self
    {
        $this->onUpdate = $callback;

        return $this;
    }

    public function onAdd(callable $callback): self
    {
        $this->onAdd = $callback;

        return $this;
    }

    public function onRemove(callable $callback): self
    {
        $this->onRemove = $callback;

        return $this;
    }

    public function sync(): bool
    {
        $syncData = $this->fetchSyncData();

        if ($syncData->isEmpty()) {
            return false;
        }

        $this->divisionIds = $this->getDivisionIds();

        $forumMemberMap = $syncData->keyBy('userid');

        $this->syncExistingMembers($forumMemberMap);
        $this->addNewMembers($forumMemberMap);

        if ($this->stats['missingForumDivision'] > 0) {
            Log::warning('Members have no division on the forum, so their forum data is not syncing', [
                'count' => $this->stats['missingForumDivision'],
            ]);
        }

        collect($this->newlyMissingForumDivision)
            ->filter(fn (Member $member) => $member->division)
            ->groupBy('division_id')
            ->each(fn (Collection $members) => $members->first()->division->notify(
                new NotifyDivisionMissingForumDivision($members->map(fn (Member $member) => [
                    'name' => $member->name,
                    'url'  => route('member', $member->getUrlParams()),
                ])->values()->all())
            ));

        return true;
    }

    public function getStats(): array
    {
        return $this->stats;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    protected function fetchSyncData(): Collection
    {
        try {
            $info = $this->divisionInfo ?? new GetDivisionInfo;

            return collect($info->data ?? [])->map(fn (array $row) => isset($row['aoddivision'])
                ? [...$row, 'aoddivision' => html_entity_decode($row['aoddivision'], ENT_QUOTES | ENT_HTML5, 'UTF-8')]
                : $row);
        } catch (Exception $exception) {
            $this->lastError = $exception->getMessage();

            return collect();
        }
    }

    protected function getDivisionIds(): Collection
    {
        return cache()->remember('division_ids', 60 * 60, function () {
            return Division::active()->pluck('name', 'id')->flip();
        });
    }

    protected function syncExistingMembers(Collection $forumMemberMap): void
    {
        $unapprovedClanIds = $this->clanIdsForRequests(
            MemberRequest::whereNull('approved_at')
        );
        $recentlyApprovedClanIds = $this->clanIdsForRequests(
            MemberRequest::where('approved_at', '>=', now()->subHours(self::APPROVAL_GRACE_HOURS))
        )->flip();

        $members = Member::whereNotIn('division_id', [0])
            ->whereNotIn('clan_id', $unapprovedClanIds)
            ->get();

        foreach ($members as $member) {
            $forumData = $forumMemberMap->get($member->clan_id);

            if (! $forumData) {
                if (! $recentlyApprovedClanIds->has($member->clan_id)) {
                    $this->handleMemberRemoval($member);
                }

                continue;
            }

            $this->updateMemberIfChanged($member, (object) $forumData);
        }
    }

    protected function clanIdsForRequests(Builder $requests): Collection
    {
        $memberDbIds = $requests->pluck('member_id');

        return $memberDbIds->isNotEmpty()
            ? Member::whereIn('id', $memberDbIds)->pluck('clan_id')
            : collect();
    }

    protected function handleMemberRemoval(Member $member): void
    {
        Log::info('Forum sync removed member', [
            'member_id'   => $member->id,
            'clan_id'     => $member->clan_id,
            'name'        => $member->name,
            'division_id' => $member->division_id,
        ]);

        if ($this->onRemove) {
            ($this->onRemove)($member->name, $member->clan_id);
        }

        try {
            $member->division->notify(new NotifyDivisionMemberRemoved(
                member: $member,
                remover: null,
                removalReason: null,
                unit: $member->unit
            ));
        } catch (Exception $exception) {
        }

        $member->reset();

        $this->stats['removed']++;
    }

    protected function updateMemberIfChanged(Member $member, object $forumData): void
    {
        if ($forumData->aoddivision === 'None') {
            $this->stats['missingForumDivision']++;

            if (! $member->forum_division_missing_since) {
                Member::whereKey($member->getKey())->update(['forum_division_missing_since' => now()]);
                $this->newlyMissingForumDivision[] = $member;
            }

            return;
        }

        if ($member->forum_division_missing_since) {
            Member::whereKey($member->getKey())->update(['forum_division_missing_since' => null]);
        }

        try {
            $newData = $this->transformForumData($forumData);
        } catch (Exception $exception) {
            $this->stats['errors']++;

            return;
        }

        $oldData = $this->extractMemberData($member);
        $updates = $this->calculateUpdates($oldData, $newData);

        if (empty($updates)) {
            return;
        }

        if ($this->onUpdate) {
            ($this->onUpdate)($member->name, array_keys($updates));
        }

        $this->applyUpdates($member, $updates, $oldData, $newData);
        $this->stats['updated']++;
    }

    protected function extractMemberData(Member $member): array
    {
        return [
            'allow_pm'            => $member->allow_pm,
            'discord'             => $member->discord,
            'discord_id'          => (int) $member->discord_id,
            'division_id'         => $member->division_id,
            'join_date'           => $member->join_date?->toDateString(),
            'name'                => $member->name,
            'posts'               => $member->posts,
            'privacy_flag'        => $member->privacy_flag,
            'last_voice_status'   => $member->last_voice_status?->value,
            'rank'                => $member->rank->value,
            'last_activity'       => $this->extractTimestamp($member->last_activity),
            'last_voice_activity' => $this->extractTimestamp($member->last_voice_activity),
        ];
    }

    protected function extractTimestamp($datetime): ?int
    {
        if (! $datetime) {
            return null;
        }

        $timestamp = $datetime->timestamp;

        if ($timestamp < 0) {
            return null;
        }

        return $timestamp;
    }

    protected function transformForumData(object $forumData): array
    {
        $joinDate = $this->normalizeJoinDate($forumData->joindate ?? null);

        return [
            'allow_pm'    => $forumData->allow_pm,
            'discord'     => $forumData->discordtag,
            'discord_id'  => $this->normalizeDiscordId($forumData->discordid),
            'division_id' => $this->divisionIds[$forumData->aoddivision],
            ...($joinDate ? ['join_date' => $joinDate] : []),
            'name'                => str_replace('AOD_', '', $forumData->username),
            'posts'               => $forumData->postcount,
            'privacy_flag'        => $forumData->allow_export === 'yes' ? 1 : 0,
            'last_voice_status'   => $this->normalizeDiscordStatus($forumData->lastdiscord_status),
            'last_activity'       => $this->normalizeTimestamp($forumData->lastactivity),
            'last_voice_activity' => $this->normalizeTimestamp($forumData->lastdiscord_connect),
            'rank'                => $this->calculateRank($forumData->aodrankval),
        ];
    }

    protected function normalizeJoinDate(mixed $joinDate): ?string
    {
        if ($joinDate === null || $joinDate === '' || $joinDate === 0 || $joinDate === '0') {
            return null;
        }

        try {
            $date = is_numeric($joinDate)
                ? Carbon::createFromTimestamp((int) $joinDate, config('app.timezone'))
                : Carbon::parse($joinDate);
        } catch (Exception) {
            return null;
        }

        return $date->year < 1990 ? null : $date->toDateString();
    }

    protected function calculateRank(int $forumRank): int
    {
        $rank = $forumRank - self::FORUM_RANK_OFFSET;

        return max(1, $rank);
    }

    protected function normalizeDiscordStatus(?string $status): string
    {
        if (empty($status)) {
            return 'never_configured';
        }

        return $status;
    }

    protected function normalizeDiscordId($discordId): int
    {
        if (empty($discordId)) {
            return 0;
        }

        return (int) $discordId;
    }

    protected function normalizeTimestamp($timestamp): ?int
    {
        if (empty($timestamp) || $timestamp === '0' || $timestamp === '0000-00-00 00:00:00') {
            return null;
        }

        return (int) $timestamp;
    }

    protected function calculateUpdates(array $oldData, array $newData): array
    {
        $updates = [];

        foreach (self::SYNCABLE_FIELDS as $field) {
            if (! array_key_exists($field, $newData)) {
                continue;
            }

            $oldValue = $oldData[$field] ?? null;
            $newValue = $newData[$field] ?? null;

            if ($oldValue != $newValue) {
                $updates[$field] = $newValue;
            }
        }

        return $updates;
    }

    protected function applyUpdates(Member $member, array $updates, array $oldData, array $newData): void
    {
        if (isset($updates['name']) && $user = $member->user) {
            $user->update(['name' => $updates['name']]);
        }

        if (isset($updates['division_id'])) {
            $member->moveToDivision($updates['division_id']);
            unset($updates['division_id']);
        }

        $member->update($updates);
    }

    protected function addNewMembers(Collection $forumMemberMap): void
    {
        $existingIds = Member::where('division_id', '!=', 0)
            ->pluck('clan_id')
            ->flip();

        $newMembers = $forumMemberMap
            ->filter(fn ($m) => $m['aoddivision'] !== 'None')
            ->filter(fn ($m) => ! $existingIds->has($m['userid']));

        foreach ($newMembers as $forumMember) {
            $this->createMember((object) $forumMember);
        }
    }

    protected function createMember(object $forumMember): void
    {
        try {
            $data = $this->transformForumData($forumMember);

            Member::updateOrCreate(
                ['clan_id' => $forumMember->userid],
                $data
            );

            if ($this->onAdd) {
                ($this->onAdd)($forumMember->username, $forumMember->userid);
            }

            $this->stats['added']++;
        } catch (Exception $exception) {
            $this->stats['errors']++;
        }
    }
}
