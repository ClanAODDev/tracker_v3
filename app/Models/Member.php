<?php

namespace App\Models;

use App\Activities\RecordsActivity;
use App\Authorization\UnitHierarchy;
use App\Enums\Ability;
use App\Enums\DiscordStatus;
use App\Enums\Position;
use App\Enums\Rank;
use App\Enums\Role;
use App\Enums\UnitLevel;
use App\Models\Member\HasCustomAttributes;
use App\Models\Member\HasUnits;
use App\Presenters\MemberPresenter;
use App\Services\Units\UnitAssignment;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Unguarded]
class Member extends Model
{
    use HasCustomAttributes;
    use HasFactory;
    use HasUnits;
    use Notifiable;
    use RecordsActivity;
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Member $member) {
            $member->guid ??= self::generateGuid();
        });

        static::updating(function (Member $member) {
            if ($member->isDirty('guid') && $member->getOriginal('guid') !== null) {
                $member->guid = $member->getOriginal('guid');
            }

            if ($member->isDirty('trainer_member_id') && $member->trainer_member_id !== null && ! $member->isDirty('last_trained_at')) {
                $member->last_trained_at = now();
            }
        });

        static::deleting(function (Member $member) {
            $member->transfers()->pending()->delete();
            $member->discardPendingRankActions();
        });
    }

    public static function generateGuid(): string
    {
        do {
            $guid = Str::random(10);
        } while (ctype_digit($guid) || self::withTrashed()->where('guid', $guid)->exists());

        return $guid;
    }

    public function routeNotificationForBot(): ?string
    {
        return $this->discord;
    }

    protected $casts = [
        'pending_member'            => 'boolean',
        'flagged_for_inactivity'    => 'boolean',
        'join_date'                 => 'datetime',
        'last_activity'             => 'datetime',
        'last_voice_activity'       => 'datetime',
        'last_promoted_at'          => 'datetime',
        'last_trained_at'           => 'datetime',
        'xo_at'                     => 'datetime',
        'co_at'                     => 'datetime',
        'last_activity_reminder_at' => 'datetime',

        'discord_id' => 'string',

        'position'                     => Position::class,
        'rank'                         => Rank::class,
        'last_voice_status'            => DiscordStatus::class,
        'forum_division_missing_since' => 'datetime',

        'groups' => 'array',
    ];

    public function awards(): HasMany
    {
        return $this->hasMany(MemberAward::class, 'member_id')
            ->with(['award' => fn ($q) => $q->withCount('recipients')])
            ->where('approved', true);
    }

    public function present(): MemberPresenter
    {
        return new MemberPresenter($this);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function activityRemindedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activity_reminded_by_id');
    }

    public function activityReminders(): HasMany
    {
        return $this->hasMany(ActivityReminder::class, 'member_id')->latest();
    }

    public function latestActivityReminder(): HasOne
    {
        return $this->hasOne(ActivityReminder::class, 'member_id')->latestOfMany();
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class, 'member_id')->latest();
    }

    public function rankActions(): HasMany
    {
        return $this->hasMany(RankAction::class, 'member_id')->latest();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'member_id')->latest();
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(MemberFieldValue::class);
    }

    /**
     * Values for this member's own division's currently-defined fields, keyed by field key.
     * Stale values left over from a previous division (or a field since deleted) are excluded.
     *
     * @return Collection<string, string>
     */
    public function customFieldValues(): Collection
    {
        return $this->fieldValues()
            ->whereHas('field', fn ($query) => $query->where('division_id', $this->division_id))
            ->with('field')
            ->get()
            ->mapWithKeys(fn (MemberFieldValue $value) => [$value->field->key => $value->value]);
    }

    public function positionLabel(): ?string
    {
        return $this->leaderLevel()?->leader_title ?? $this->position?->getLabel();
    }

    public function positionAbbreviation(): ?string
    {
        return $this->leaderLevel()?->leaderAbbreviation() ?: ($this->position?->getAbbreviation() ?: null);
    }

    public function leaderLevel(): ?DivisionUnitLevel
    {
        if (! in_array($this->position, [Position::SQUAD_LEADER, Position::PLATOON_LEADER], true)) {
            return null;
        }

        $depth = $this->ledUnit?->depth ?? $this->unit?->depth;

        return $depth ? $this->division?->unitLevel($depth) : null;
    }

    public function hasNoDivision(): bool
    {
        return $this->division_id === null || $this->division_id === 0;
    }

    public function moveToDivision(int $divisionId): void
    {
        $units = app(UnitAssignment::class);

        Unit::query()->where('leader_member_id', $this->id)->get()
            ->each(fn (Unit $unit) => $units->setLeader($unit, null));

        $this->update([
            'unit_id'     => null,
            'division_id' => $divisionId,
            'position'    => $this->position === Position::CLAN_ADMIN ? Position::CLAN_ADMIN : Position::MEMBER,
        ]);
    }

    public function reset(): void
    {
        app(UnitAssignment::class)->clearLeadership([$this->id]);

        $this->update([
            'unit_id'                => null,
            'division_id'            => 0,
            'position'               => Position::MEMBER,
            'flagged_for_inactivity' => false,
            'groups'                 => null,
        ]);

        $this->transfers()->pending()->delete();
        $this->discardPendingRankActions();
        $this->leave()->delete();
        $this->partTimeDivisions()->detach();

        $divisionSpecificTagIds = $this->tags()->whereNotNull('division_tags.division_id')->pluck('division_tags.id');
        $this->tags()->detach($divisionSpecificTagIds);

        User::where('member_id', $this->id)
            ->whereNot('role', Role::BANNED)
            ->update(['role' => Role::MEMBER]);
    }

    public function discardPendingRankActions(): void
    {
        $this->rankActions()->pending()->get()->each->delete();
    }

    #[Scope]
    protected function unassignedSquadLeaders(Builder $query): void
    {
        $query
            ->where('position', Position::SQUAD_LEADER)
            ->whereNotIn('id', Unit::query()->ofTier(UnitLevel::Squad)->whereNotNull('leader_member_id')->select('leader_member_id'));
    }

    #[Scope]
    protected function unassignedPlatoonLeaders(Builder $query): void
    {
        $query
            ->where('position', Position::PLATOON_LEADER)
            ->whereNotIn('id', Unit::query()->ofTier(UnitLevel::Platoon)->whereNotNull('leader_member_id')->select('leader_member_id'));
    }

    public function partTimeDivisions(): BelongsToMany
    {
        return $this->belongsToMany(Division::class, 'division_parttimer')->withTimestamps();
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recruiter_member_id');
    }

    public function recruits(): HasMany
    {
        return $this->hasMany(self::class, 'recruiter_member_id');
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(self::class, 'trainer_member_id');
    }

    public function leave(): HasOne
    {
        return $this->hasOne(Leave::class, 'member_id');
    }

    public function expiredLeave(): HasOne
    {
        return $this->hasOne(Leave::class, 'member_id')->where('end_date', '<', today());
    }

    public function memberRequest(): HasOne
    {
        return $this->hasOne(MemberRequest::class, 'member_id');
    }

    public function activeLeave(): HasOne
    {
        return $this->hasOne(Leave::class, 'member_id')->where('end_date', '>', today());
    }

    public function memberHandles(): HasMany
    {
        return $this->hasMany(MemberHandle::class);
    }

    public function handles(): BelongsToMany
    {
        return $this->belongsToMany(Handle::class)->withPivot('value', 'primary');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(DivisionTag::class, 'member_tag')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function compromisedSince(): ?Carbon
    {
        $assignedAt = $this->tags()->compromised()->first()?->pivot->created_at;

        return $assignedAt ? Carbon::parse($assignedAt) : null;
    }

    public function isDivisionLeader(Division $division): bool
    {
        return $this->division->id === $division->id && in_array($this->position, [
            Position::EXECUTIVE_OFFICER,
            Position::COMMANDING_OFFICER,
        ], true);
    }

    #[Scope]
    protected function missingForumDivision(Builder $query): void
    {
        $query->whereNotNull('forum_division_missing_since');
    }

    #[Scope]
    protected function voiceIssues(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->misconfiguredDiscord()->orWhere->missingForumDivision());
    }

    #[Scope]
    protected function misconfiguredDiscord(Builder $query): void
    {
        $query->whereIn('last_voice_status', [
            DiscordStatus::NEVER_CONNECTED,
            DiscordStatus::NEVER_CONFIGURED,
            DiscordStatus::DISCONNECTED,
        ]);
    }

    public function getDiscordUrl(): ?string
    {
        if (! $this->discord_id) {
            return null;
        }

        return sprintf('https://discordapp.com/users/%s', $this->discord_id);
    }

    public function getDiscordAvatarUrl(): ?string
    {
        if (! $this->discord_id) {
            return null;
        }

        if ($this->discord_avatar) {
            return sprintf('https://cdn.discordapp.com/avatars/%s/%s.png?size=64', $this->discord_id, $this->discord_avatar);
        }

        return sprintf('https://cdn.discordapp.com/embed/avatars/%d.png', abs((int) $this->discord_id >> 22) % 6);
    }

    public function isRank(array|Rank $rank): bool
    {
        if (! $this->rank instanceof Rank) {
            return false;
        }

        if (is_array($rank)) {
            return in_array($this->rank, $rank, true);
        }

        return $this->rank === $rank;
    }

    public function isAtLeast(Rank $rank): bool
    {
        return $this->rank instanceof Rank && $this->rank->isAtLeast($rank);
    }

    public function isAbove(Rank $rank): bool
    {
        return $this->rank instanceof Rank && $this->rank->isAbove($rank);
    }

    public function isAtMost(Rank $rank): bool
    {
        return $this->rank instanceof Rank && $this->rank->isAtMost($rank);
    }

    public function outranks(Member $other): bool
    {
        return $this->rank instanceof Rank
            && $other->rank instanceof Rank
            && $this->rank->isAbove($other->rank);
    }

    public function getUrlParams(): array
    {
        return [$this->guid, $this->rank->getAbbreviation() . '-' . $this->name];
    }

    public function getRouteKeyName(): string
    {
        return 'guid';
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        if ($field === null && ctype_digit((string) $value)) {
            return $this->where('clan_id', (int) $value)->first();
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public static function isLegacyRouteKey(?string $value): bool
    {
        return $value !== null && ctype_digit($value);
    }

    public function memberRequests(): HasMany
    {
        return $this->hasMany(MemberRequest::class, 'requester_id');
    }

    public static function isValidForumName(string $name): bool
    {
        return ! preg_match('/[<>&"\']/u', $name);
    }

    public function botResponse(): array
    {
        $division = ($this->division)
            ? "{$this->division->name} Division"
            : 'Ex-AOD';

        $memberLink = route('member', $this->getUrlParams());

        $links = [
            "[Forum]({$this->AODProfileLink})",
            "[Tracker]({$memberLink})",
        ];

        $properties = [
            "Discord activity: {$this->present()->lastActive('last_voice_activity', ['weeks', 'months'])}",
            'Discord Username: ' . ($this->discord ?? 'Not set'),
        ];

        return [
            'name'  => "{$this->present()->rankName} ({$this->clan_id}) - {$division}",
            'value' => 'Profiles: '
                . implode(', ', $links)
                . PHP_EOL
                . implode(PHP_EOL, $properties),
        ];
    }

    #[Scope]
    protected function eligibleForRankAction(Builder $query, $user, ?string $search = null): Builder
    {
        $currentMember = $user->member;
        $roleLimits    = [
            'squadLeader'    => config('aod.rank.max_squad_leader'),
            'platoonLeader'  => config('aod.rank.max_platoon_leader'),
            'divisionLeader' => config('aod.rank.max_division_leader'),
        ];

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($user->can(Ability::RequestDivisionRankActions) && ! $user->can(Ability::ActAcrossDivisions)) {
            return $query
                ->where('id', '<>', $currentMember->id)
                ->where('division_id', $currentMember->division_id)
                ->where('rank', '<', $roleLimits['divisionLeader'])
                ->where('rank', '<=', $currentMember->rank->value);
        }

        $units = app(UnitHierarchy::class);

        return $query
            ->where('id', '<>', $currentMember->id)
            ->when($user->isMember() || $units->leadershipLevel($user) === UnitLevel::Squad, fn (Builder $query) => $units
                ->scopeToLedUnit($query, $currentMember, UnitLevel::Squad)
                ->where('rank', '<', $roleLimits['squadLeader'])
            )
            ->when($units->leadershipLevel($user) === UnitLevel::Platoon, fn (Builder $query) => $units
                ->scopeToLedUnit($query, $currentMember, UnitLevel::Platoon)
                ->where('rank', '<', $roleLimits['platoonLeader'])
            )
            ->when($user->isDivisionLeader() && ! $user->can(Ability::ActAcrossDivisions), fn (Builder $query) => $query
                ->where('division_id', $currentMember->division_id)
                ->where('rank', '<', $roleLimits['divisionLeader'])
            )
            ->when($user->can(Ability::ActAcrossDivisions), fn (Builder $query) => $query
                ->where('division_id', '!=', 0)
            )
            ->where('rank', '<=', $currentMember->rank->value);
    }
}
