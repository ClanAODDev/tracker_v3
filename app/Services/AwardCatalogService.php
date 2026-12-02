<?php

namespace App\Services;

use App\Models\Award;
use App\Models\Division;
use App\Models\MemberAward;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class AwardCatalogService
{
    /**
     * Group every award that has a prerequisite chain (in either direction) into
     * ordered tiers, so `AwardIndexData`/`AwardController::tiered()` can present
     * each chain as one entry instead of one per tier.
     */
    public function buildTieredGroups(): array
    {
        $awardsWithChains = Award::active()
            ->where(function ($q) {
                $q->whereNotNull('prerequisite_award_id')
                    ->orWhereHas('dependents');
            })
            ->withCount('recipients')
            ->with('division')
            ->orderBy('display_order')
            ->get();

        $awardsById   = $awardsWithChains->keyBy('id');
        $dependentMap = $awardsWithChains
            ->filter(fn ($a) => $a->prerequisite_award_id !== null)
            ->keyBy('prerequisite_award_id');

        // One query for every tiered award's recipients instead of one `count()`
        // query per chain below — grouped by award so each chain's distinct
        // member count can still be computed in memory.
        $recipientsByAward = MemberAward::whereIn('award_id', $awardsWithChains->pluck('id'))
            ->where('approved', true)
            ->whereHas('member', fn ($q) => $q->where('division_id', '>', 0))
            ->get(['award_id', 'member_id'])
            ->groupBy('award_id');

        $processed = [];
        $groups    = [];

        foreach ($awardsWithChains as $award) {
            if (in_array($award->id, $processed)) {
                continue;
            }

            $chain   = collect([$award]);
            $current = $awardsById->get($award->prerequisite_award_id);
            while ($current) {
                $chain->push($current);
                $current = $awardsById->get($current->prerequisite_award_id);
            }

            $current = $award;
            while ($next = $dependentMap->get($current->id)) {
                $chain->push($next);
                $current = $next;
            }

            $chain = $chain->unique('id')->sortBy('display_order')->values();

            $chainIds  = $chain->pluck('id')->toArray();
            $processed = array_merge($processed, $chainIds);

            $topTier        = $chain->last();
            $recipientCount = collect($chainIds)
                ->flatMap(fn ($id) => $recipientsByAward->get($id, collect())->pluck('member_id'))
                ->unique()
                ->count();

            $baseTier  = $chain->first();
            $groupName = $baseTier->tiered_group_name ?? $this->getTieredGroupName($chain);
            $division  = $baseTier->division;
            $groups[]  = [
                'name'           => $groupName,
                'slug'           => Str::slug($groupName),
                'description'    => $baseTier->tiered_group_description ?? $this->getTieredGroupDescription($chain, $groupName),
                'tiers'          => $chain,
                'topTier'        => $topTier,
                'recipientCount' => $recipientCount,
                'division_id'    => $division?->id,
                'division'       => $division,
            ];
        }

        return $groups;
    }

    /**
     * @return list<array{name: string, description: ?string, image: string, rarity: string, rarity_label: string, recipients: int, tiers: ?int}>
     */
    public function forSite(Division $division): array
    {
        $groups    = collect($this->buildTieredGroups());
        $tieredIds = $groups->flatMap(fn (array $group) => $group['tiers']->pluck('id'))->all();

        $grouped = $groups
            ->filter(fn (array $group) => $group['division_id'] === $division->id && $group['tiers']->first()->show_on_site)
            ->map(fn (array $group) => $this->siteEntry($group['topTier'], $group['recipientCount'], $group['name'], $group['description'], $group['tiers']->count()));

        $singles = Award::active()
            ->where('division_id', $division->id)
            ->where('show_on_site', true)
            ->whereNotIn('id', $tieredIds)
            ->withCount('recipients')
            ->get()
            ->map(fn (Award $award) => $this->siteEntry($award, $award->recipients_count, $award->name, $award->description, null));

        return $grouped->concat($singles)
            ->filter(fn (array $entry) => $entry['recipients'] > 0)
            ->sortBy([['recipients', 'asc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    private function siteEntry(Award $award, int $recipients, string $name, ?string $description, ?int $tiers): array
    {
        $rarity = $award->getRarity($recipients);

        return [
            'name'         => $name,
            'description'  => $description,
            'image'        => $award->getImagePath(),
            'rarity'       => $rarity,
            'rarity_label' => config("aod.awards.rarity.{$rarity}.label"),
            'recipients'   => $recipients,
            'tiers'        => $tiers,
        ];
    }

    private function getTieredGroupName(Collection $chain): string
    {
        $names = $chain->pluck('name')->toArray();

        if (collect($names)->contains(fn ($n) => str_contains($n, 'Years of Service'))) {
            return 'AOD Tenure';
        }

        $commonWords = [];
        $firstWords  = explode(' ', $names[0]);
        foreach ($firstWords as $word) {
            if (collect($names)->every(fn ($n) => str_contains($n, $word))) {
                $commonWords[] = $word;
            }
        }

        return ! empty($commonWords) ? implode(' ', $commonWords) : $chain->first()->name . ' Series';
    }

    private function getTieredGroupDescription(Collection $chain, string $groupName): string
    {
        $tierCount = $chain->count();
        $topTier   = $chain->last();

        if (str_contains($groupName, 'Tenure')) {
            return 'Recognition for years of dedicated service to the Angels of Death clan. Each tier represents a milestone in your AOD journey.';
        }

        return "A {$tierCount}-tier progression culminating in {$topTier->name}. Earn each tier in sequence to complete the set.";
    }
}
