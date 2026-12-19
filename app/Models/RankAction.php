<?php

namespace App\Models;

use App\Authorization\UnitHierarchy;
use App\Enums\Ability;
use App\Enums\Rank;
use App\Enums\UnitLevel;
use Flashadvocate\FilamentReactions\Concerns\HasReactions;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kirschbaum\Commentions\Contracts\Commentable;
use Kirschbaum\Commentions\HasComments;

#[Unguarded]
class RankAction extends Model implements Commentable
{
    use HasComments;
    use HasFactory;
    use HasReactions;

    protected $casts = [
        'rank'                          => Rank::class,
        'approved_at'                   => 'datetime',
        'accepted_at'                   => 'datetime',
        'awarded_at'                    => 'datetime',
        'declined_at'                   => 'datetime',
        'acceptance_sent_at'            => 'datetime',
        'acceptance_expiry_notified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (RankAction $action) {
            $action->comments()->delete();
            $action->reactions()->delete();
        });
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    #[Scope]
    protected function approvedAndAccepted(Builder $query): void
    {
        $query->whereNotNull('approved_at')->whereNotNull('accepted_at');
    }

    #[Scope]
    protected function pending(Builder $query): Builder
    {
        return $query->where(function ($query) {
            $query->whereNull('approved_at')
                ->whereNull('denied_at')
                ->orWhere(function ($query) {
                    $query->whereNotNull('approved_at')
                        ->whereNull('accepted_at')
                        ->whereNull('declined_at');
                });
        });
    }

    #[Scope]
    protected function acceptanceExpired(Builder $query): void
    {
        $query->whereNotNull('approved_at')
            ->whereNotNull('acceptance_sent_at')
            ->where('acceptance_sent_at', '<=', now()->subMinutes(config('aod.rank.promotion_acceptance_mins')))
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->whereNull('denied_at')
            ->whereNull('acceptance_expiry_notified_at');
    }

    #[Scope]
    protected function forUser(Builder $query, $user): Builder
    {
        $member          = $user->member;
        $userRank        = $member->rank->value;
        $currentMemberId = $member->id;

        $query->whereHas('member', function (Builder $memberQuery) use ($user, $member) {
            $memberQuery
                ->when(app(UnitHierarchy::class)->leadershipLevel($user), fn ($q, UnitLevel $level) => app(UnitHierarchy::class)->scopeToLedUnit($q, $member, $level))
                ->when(! $user->can(Ability::ActAcrossDivisions), fn ($q) => $q->where('division_id', $member->division_id));
        });

        $query->where(function ($q) use ($userRank, $currentMemberId) {
            $q->where(function ($q1) use ($userRank, $currentMemberId) {
                $q1->where('rank', '<', $userRank)
                    ->where('member_id', '<>', $currentMemberId);
            })
                ->orWhere('requester_id', $currentMemberId);
        });

        return $query;
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function actionable(): bool
    {
        return is_null($this->approved_at) && is_null($this->denied_at);
    }

    public function resolvedByRecipient(): bool
    {
        return collect([
            $this->accepted_at,
            $this->declined_at,
        ])->filter()->isNotEmpty();
    }

    public function requiresAcceptance(): bool
    {
        return $this->rank->isPromotion($this->member->rank)
            && $this->rank->value > Rank::PRIVATE_FIRST_CLASS->value;
    }

    public function canForceAccept(): bool
    {
        return $this->isApproved()
            && is_null($this->accepted_at)
            && is_null($this->declined_at)
            && is_null($this->denied_at)
            && $this->rank->isPromotion($this->member->rank)
            && (! $this->rank->isOfficer() || $this->awarded_at !== null);
    }

    public function markAcceptanceSent(): static
    {
        $this->update([
            'acceptance_sent_at'            => now(),
            'acceptance_expiry_notified_at' => null,
        ]);

        return $this;
    }

    public function clearAcceptanceSent(): static
    {
        $this->update(['acceptance_sent_at' => null]);

        return $this;
    }

    public function markAcceptanceExpiryNotified(): static
    {
        $this->update(['acceptance_expiry_notified_at' => now()]);

        return $this;
    }

    public function forceAccept(Member $acceptedBy): static
    {
        $this->accept();

        $this->comment(
            sprintf('Promotion accepted on behalf of the member by %s.', $acceptedBy->name),
            $acceptedBy->user
        );

        return $this;
    }

    public function approve(): static
    {
        $this->update([
            'approver_id' => auth()->user()->member_id,
            'approved_at' => now(),
        ]);

        return $this;
    }

    public function award(): static
    {
        $this->update(['awarded_at' => now()]);

        return $this;
    }

    public function approveAndAccept(): static
    {
        $now = now();

        $this->update([
            'approved_at' => $now,
            'accepted_at' => $now,
            'awarded_at'  => $now,
        ]);

        return $this;
    }

    public function accept(): static
    {
        $this->update(['accepted_at' => now()]);

        return $this;
    }

    public function decline(): static
    {
        $this->update(['declined_at' => now()]);

        return $this;
    }

    public function deny(string $denyReason): static
    {
        $this->update([
            'deny_reason' => $denyReason,
            'denied_at'   => now(),
        ]);

        return $this;
    }
}
