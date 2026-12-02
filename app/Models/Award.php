<?php

namespace App\Models;

use App\Enums\Ability;
use App\Jobs\PurgeSiteDivisionCache;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

#[Unguarded]
class Award extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $casts = [
        'active'        => 'boolean',
        'allow_request' => 'boolean',
        'repeatable'    => 'boolean',
        'show_on_site'  => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $award) {
            if ($award->isDirty('name')) {
                throw new LogicException("Award #{$award->id} cannot be renamed: code looks awards up by name (see `TenureAwardService`). Deactivate it and create a new award instead.");
            }
        });

        static::deleting(function (self $award) {
            $award->recipients()->delete();
        });

        static::saved(fn (self $award) => $award->purgeSiteCache());

        static::deleted(fn (self $award) => $award->purgeSiteCache());
    }

    private function purgeSiteCache(): void
    {
        $divisionIds = array_filter([$this->division_id, $this->getOriginal('division_id')]);

        Division::whereKey(array_unique($divisionIds))
            ->pluck('slug')
            ->each(fn (string $slug) => PurgeSiteDivisionCache::dispatch($slug)->afterCommit());
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(MemberAward::class, 'award_id')
            ->where('approved', true)
            ->whereHas('member', fn ($q) => $q->where('division_id', '>', 0))
            ->with('member');
    }

    public function unapprovedRecipients(): HasMany
    {
        return $this->hasMany(MemberAward::class, 'award_id')
            ->where('approved', false)
            ->with('member');
    }

    #[Scope]
    protected function active($query): void
    {
        $query->where('active', true);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class)->select('id', 'name', 'slug', 'active', 'logo');
    }

    public function prerequisite(): BelongsTo
    {
        return $this->belongsTo(Award::class, 'prerequisite_award_id');
    }

    public function dependents(): HasMany
    {
        return $this->hasMany(Award::class, 'prerequisite_award_id');
    }

    public function getPrerequisiteChain(): array
    {
        $chain   = [];
        $current = $this->prerequisite;

        while ($current) {
            $chain[] = $current;
            $current = $current->prerequisite;
        }

        return $chain;
    }

    public function isPartOfTieredGroup(): bool
    {
        return $this->prerequisite_award_id !== null || $this->dependents()->exists();
    }

    public function getRarity(?int $count = null): string
    {
        $count ??= $this->recipients_count ?? $this->recipients()->count();

        foreach (config('aod.awards.rarity') as $key => $thresholds) {
            if ($count >= $thresholds['min'] && ($thresholds['max'] === null || $count <= $thresholds['max'])) {
                return $key;
            }
        }

        return 'common';
    }

    public function getImagePath(): string
    {
        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return asset(Storage::url($this->image));
        }

        return asset(config('aod.logo'));
    }

    public function canBeRequestedBy(?User $user = null): bool
    {
        $user ??= auth()->user();

        if (! $user) {
            return false;
        }

        $isOfficerOrAbove = $user->can(Ability::RequestAwards);
        $isRequestable    = $this->allow_request || $isOfficerOrAbove;
        $isDivisionActive = $this->division?->active ?? true;

        return $isRequestable && $isDivisionActive;
    }

    public function getTieredGroupSlug(): ?string
    {
        if (! $this->isPartOfTieredGroup()) {
            return null;
        }

        $chain = collect([$this])->merge($this->getPrerequisiteChain());

        $current = $this;
        while ($dependent = self::where('prerequisite_award_id', $current->id)->first()) {
            $chain->push($dependent);
            $current = $dependent;
        }

        $baseTier = $chain->sortBy('display_order')->first();

        if ($baseTier->tiered_group_name) {
            return Str::slug($baseTier->tiered_group_name);
        }

        $names = $chain->pluck('name')->toArray();

        if (collect($names)->contains(fn ($n) => str_contains($n, 'Years of Service'))) {
            return 'aod-tenure';
        }

        $commonWords = [];
        $firstWords  = explode(' ', $names[0]);
        foreach ($firstWords as $word) {
            if (collect($names)->every(fn ($n) => str_contains($n, $word))) {
                $commonWords[] = $word;
            }
        }

        $groupName = ! empty($commonWords) ? implode(' ', $commonWords) : $chain->first()->name . ' Series';

        return Str::slug($groupName);
    }
}
