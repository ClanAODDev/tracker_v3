<?php

namespace App\Models;

use App\Enums\Ability;
use App\Enums\Rank;
use App\Enums\TagVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'division_id',
    'name',
    'visibility',
])]
class DivisionTag extends Model
{
    use HasFactory;

    public const COMPROMISED = 'Compromised';

    protected $casts = [
        'visibility' => TagVisibility::class,
    ];

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'member_tag')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    #[Scope]
    protected function global(Builder $query): Builder
    {
        return $query->whereNull('division_id');
    }

    #[Scope]
    protected function compromised(Builder $query): Builder
    {
        return $query->whereNull('division_id')->where('name', self::COMPROMISED);
    }

    #[Scope]
    protected function byDivision(Builder $query, int $divisionId): Builder
    {
        return $query->where('division_id', $divisionId);
    }

    #[Scope]
    protected function forDivision(Builder $query, int $divisionId): Builder
    {
        return $query->where(function ($q) use ($divisionId) {
            $q->where('division_id', $divisionId)
                ->orWhereNull('division_id');
        })->orderByRaw('division_id IS NULL')->orderBy('name');
    }

    public function isGlobal(): bool
    {
        return $this->division_id === null;
    }

    public function isVisibleTo(?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user) {
            return $this->visibility === TagVisibility::PUBLIC;
        }

        if ($user->can(Ability::UseSeniorLeaderTags)) {
            return true;
        }

        if ($user->can(Ability::UseOfficerTags)) {
            return in_array($this->visibility, [TagVisibility::PUBLIC, TagVisibility::OFFICERS]);
        }

        return $this->visibility === TagVisibility::PUBLIC;
    }

    #[Scope]
    protected function visibleTo(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        if (! $user) {
            return $query->where('visibility', TagVisibility::PUBLIC);
        }

        if ($user->can(Ability::UseSeniorLeaderTags)) {
            return $query;
        }

        if ($user->can(Ability::UseOfficerTags)) {
            return $query->whereIn('visibility', [
                TagVisibility::PUBLIC,
                TagVisibility::OFFICERS,
            ]);
        }

        return $query->where('visibility', TagVisibility::PUBLIC);
    }

    #[Scope]
    protected function assignableBy(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->can(Ability::UseSeniorLeaderTags)) {
            return $query;
        }

        if ($user->can(Ability::UseOfficerTags)) {
            return $query->whereIn('visibility', [
                TagVisibility::PUBLIC,
                TagVisibility::OFFICERS,
            ]);
        }

        $userMember = $user->member;

        if ($userMember?->isAtLeast(Rank::SERGEANT)) {
            return $query->where('visibility', TagVisibility::PUBLIC);
        }

        return $query->whereRaw('1 = 0');
    }
}
