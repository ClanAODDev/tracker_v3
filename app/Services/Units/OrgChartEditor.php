<?php

namespace App\Services\Units;

use App\Enums\Ability;
use App\Enums\ActivityType;
use App\Enums\Position;
use App\Models\Division;
use App\Models\Member;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrgChartEditor
{
    /** Most member moves accepted in one save. */
    public const MAX_MOVES = 50;

    /** Positions that never appear on the editable chart and can never be moved. */
    public const UNMOVABLE_POSITIONS = [
        Position::COMMANDING_OFFICER,
        Position::EXECUTIVE_OFFICER,
        Position::CLAN_ADMIN,
    ];

    public function __construct(private readonly UnitAssignment $units) {}

    /**
     * What the user may edit on this division's chart, or null when they may not edit it.
     *
     * @return array{full: bool, paths: list<string>}|null
     */
    public function scopeFor(User $user, Division $division): ?array
    {
        if ($user->can(Ability::ManageAllUnits)) {
            return ['full' => true, 'paths' => []];
        }

        $member = $user->member;

        if ($member === null || (int) $member->division_id !== (int) $division->id) {
            return null;
        }

        if ($user->can(Ability::ManageUnits) || $user->isDivisionLeader()) {
            return ['full' => true, 'paths' => []];
        }

        $paths = Unit::query()
            ->where('division_id', $division->id)
            ->where('leader_member_id', $member->id)
            ->get()
            ->filter(fn (Unit $unit) => $unit->isPlatoon())
            ->pluck('path')
            ->all();

        return $paths === [] ? null : ['full' => false, 'paths' => $paths];
    }

    /**
     * Editor payload for the org chart page, or null when the user cannot edit or the division has no units.
     */
    public function editorFor(User $user, Division $division): ?array
    {
        $scope = $this->scopeFor($user, $division);

        if ($scope === null) {
            return null;
        }

        $units = $this->unitsOf($division);

        if ($units->isEmpty()) {
            return null;
        }

        $leaderIds = $units->pluck('leader_member_id')->filter()->all();
        // Unmovable positions stay out of the roster, but a unit they lead still needs its leader in the payload.
        $members = $division->members()
            ->where(fn ($q) => $q->whereNotIn('position', self::UNMOVABLE_POSITIONS)
                ->orWhereIn('id', $leaderIds))
            ->orderByDesc('rank')
            ->orderBy('name')
            ->get();

        return [
            'version'  => $this->fingerprint($division),
            'full'     => $scope['full'],
            'maxMoves' => self::MAX_MOVES,
            'saveUrl'  => route('division.structure.update', $division->slug),
            'units'    => $units->map(fn (Unit $unit) => [
                'id'             => $unit->id,
                'parentId'       => $unit->parent_id,
                'name'           => $unit->name,
                'levelLabel'     => $unit->levelLabel(),
                'leaderTitle'    => $unit->leaderTitle(),
                'leaderMemberId' => $unit->leader_member_id,
                'canReceive'     => $this->inScope($scope, $unit),
            ])->values()->all(),
            'members' => $members->map(fn (Member $member) => [
                'id'        => $member->id,
                'guid'      => $member->guid,
                'clanId'    => $member->clan_id,
                'name'      => $member->name,
                'handle'    => $division->handleSummaryFor($member),
                'rankName'  => $member->present()->rankName(),
                'rankColor' => $member->rank->getColorHex(),
                'unitId'    => $member->unit_id,
                'movable'   => $this->blockedReason($member, $leaderIds, $scope, $units) === null,
            ])->values()->all(),
        ];
    }

    /**
     * Leaders, CO/XO and clan admins never move and nobody is appointed here: only plain member moves are saved.
     *
     * @param  list<array{guid: string, unit_id: ?int}>  $moves
     */
    public function save(User $user, Division $division, string $version, array $moves): void
    {
        DB::transaction(function () use ($user, $division, $version, $moves) {
            Division::query()->whereKey($division->id)->lockForUpdate()->firstOrFail();

            $scope = $this->scopeFor($user, $division);

            if ($scope === null) {
                abort(403);
            }

            if (! hash_equals($version, $this->fingerprint($division))) {
                $this->fail('The chart changed while you were editing, so nothing was saved. Reload and try again.');
            }

            $units   = $this->unitsOf($division);
            $leaders = $units->pluck('leader_member_id')->filter()->all();
            $members = $division->members()->get()->keyBy('guid');

            $target = [];

            foreach ($moves as $move) {
                $this->assertKnown($move['guid'], $move['unit_id'], $members, $units);

                if (array_key_exists($move['guid'], $target)) {
                    $this->fail('A member can only be moved once per save.');
                }

                $target[$move['guid']] = $move['unit_id'];
            }

            $plan = [];

            foreach ($target as $guid => $unitId) {
                /** @var Member $member */
                $member = $members->get($guid);

                if ($reason = $this->blockedReason($member, $leaders, $scope, $units)) {
                    $this->fail($reason);
                }

                if ($member->unit_id === $unitId) {
                    continue;
                }

                if ($unitId !== null && ! $this->inScope($scope, $units->get($unitId))) {
                    $this->fail("{$member->name} can't be moved to a unit you don't manage.");
                }

                $plan[$member->id] = ['member' => $member, 'from' => $member->unit_id, 'to' => $unitId];
            }

            foreach ($plan as $entry) {
                $this->units->assignMember($entry['member'], $entry['to'] !== null ? $units->get($entry['to']) : null, recordActivity: false);
            }

            foreach ($plan as $entry) {
                $entry['member']->recordActivity(ActivityType::STRUCTURE_MOVE, [
                    'from' => $entry['from'] !== null ? $units->get($entry['from'])?->trailLabel() : 'Unassigned',
                    'to'   => $entry['to'] !== null ? $units->get($entry['to'])?->trailLabel() : 'Unassigned',
                ]);
            }
        });
    }

    /**
     * Hash of everything the editor depends on, so a save made against stale data is refused.
     */
    public function fingerprint(Division $division): string
    {
        $members = $division->members()->orderBy('id')->pluck('unit_id', 'id')->all();
        $units   = Unit::query()
            ->where('division_id', $division->id)
            ->orderBy('id')
            ->get(['id', 'parent_id', 'path', 'leader_member_id'])
            ->map(fn (Unit $unit) => [$unit->id, $unit->parent_id, $unit->path, $unit->leader_member_id])
            ->all();

        return hash('sha256', json_encode([$members, $units]));
    }

    /**
     * Why this member can't be moved, or null when they can.
     *
     * @param  list<int>  $leaderIds
     * @param  array{full: bool, paths: list<string>}  $scope
     */
    private function blockedReason(Member $member, array $leaderIds, array $scope, Collection $units): ?string
    {
        if (in_array($member->id, $leaderIds, true)) {
            return "{$member->name} leads a unit and can't be moved.";
        }

        if (in_array($member->position, self::UNMOVABLE_POSITIONS, true)) {
            return "{$member->name} can't be moved.";
        }

        if (! $scope['full'] && $member->unit_id !== null && ! $this->inScope($scope, $units->get($member->unit_id))) {
            return "{$member->name} is outside the units you manage.";
        }

        return null;
    }

    /**
     * @return Collection<int, Unit>
     */
    private function unitsOf(Division $division): Collection
    {
        return Unit::query()
            ->where('division_id', $division->id)
            ->with('division.unitLevels')
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  array{full: bool, paths: list<string>}  $scope
     */
    private function inScope(array $scope, ?Unit $unit): bool
    {
        if ($unit === null) {
            return false;
        }

        if ($scope['full']) {
            return true;
        }

        foreach ($scope['paths'] as $path) {
            if (str_starts_with($unit->path, $path)) {
                return true;
            }
        }

        return false;
    }

    private function assertKnown(string $guid, ?int $unitId, Collection $members, Collection $units): void
    {
        if (! $members->has($guid)) {
            $this->fail('One of the members is not in this division.');
        }

        if ($unitId !== null && ! $units->has($unitId)) {
            $this->fail('One of the units is not in this division.');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['structure' => $message]);
    }
}
