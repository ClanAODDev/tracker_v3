<?php

namespace App\Services;

use App\Enums\ActivityType;
use App\Enums\Position;
use App\Exceptions\RecruitmentFailedException;
use App\Jobs\SyncDiscordMember;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberRequest;
use App\Models\Note;
use App\Models\RankAction;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\Channel\NotifyDivisionNewExternalRecruit;
use App\Notifications\Channel\NotifyDivisionNewMemberRecruited;
use Illuminate\Support\Facades\DB;

class RecruitmentService
{
    public function __construct(private readonly MemberHandleService $handles = new MemberHandleService) {}

    /**
     * @throws RecruitmentFailedException
     */
    public function createMember(
        int $clanId,
        string $name,
        Division $division,
        int $rankId,
        ?int $unitId,
        array $handles,
        Member $recruiter
    ): Member {
        $existing = Member::where('clan_id', $clanId)->first();

        if ($existing && ! $existing->hasNoDivision()) {
            throw new RecruitmentFailedException(
                'This member already exists in the Tracker. Use the transfer process to move them between divisions instead.'
            );
        }

        $unit = null;

        if (! $division->isFlat()) {
            $unit = $division->units()->find($unitId);

            if (! $unit) {
                throw new RecruitmentFailedException('Selected unit does not belong to this division.');
            }
        }

        return DB::transaction(function () use (
            $clanId,
            $name,
            $division,
            $rankId,
            $unit,
            $handles,
            $recruiter
        ) {
            $member = Member::firstOrNew(['clan_id' => $clanId]);

            $member->fill([
                'name'                   => $name,
                'join_date'              => $member->join_date ?? now(),
                'last_activity'          => now(),
                'recruiter_member_id'    => $recruiter->id,
                'rank'                   => $rankId,
                'position'               => Position::MEMBER,
                'division_id'            => $division->id,
                'flagged_for_inactivity' => false,
                'last_promoted_at'       => now(),
                'unit_id'                => $unit?->id,
            ])->save();

            $this->handles->setForDivision($member, $division, $handles);

            $member->recordActivity(ActivityType::RECRUITED);

            RankAction::create([
                'member_id'     => $member->id,
                'rank'          => $rankId,
                'justification' => 'New recruit',
                'requester_id'  => $recruiter->id,
            ])->approveAndAccept();

            Transfer::create([
                'member_id'   => $member->id,
                'division_id' => $division->id,
                'approved_at' => now(),
            ]);

            return $member;
        });
    }

    public function createMemberRequest(Member $member, Division $division, Member $requester): void
    {
        if (MemberRequest::pending()->whereMemberId($member->id)->exists()) {
            return;
        }

        MemberRequest::create([
            'requester_id' => $requester->id,
            'member_id'    => $member->id,
            'division_id'  => $division->id,
        ]);
    }

    /**
     * Shared post-creation housekeeping for a freshly recruited member,
     * regardless of whether they came through the plain or Discord flow:
     * open the member request, notify the division, and queue a Discord sync.
     */
    public function finalizeRecruitment(Member $member, Division $division, Member $recruiter): void
    {
        $this->createMemberRequest($member, $division, $recruiter);

        $this->notifyDivisionOfRecruit($member, $division);

        SyncDiscordMember::dispatch($member);
    }

    private function notifyDivisionOfRecruit(Member $member, Division $division): void
    {
        if ($division->id !== auth()->user()->member->division_id) {
            $division->notify(new NotifyDivisionNewExternalRecruit($member, auth()->user()));

            return;
        }

        $division->notify(new NotifyDivisionNewMemberRecruited($member, auth()->user()));
    }

    public function withdrawRecruitment(MemberRequest $request): void
    {
        $member = $request->member;

        if ($request->approved_at !== null || ! $member || (int) $member->division_id !== (int) $request->division_id) {
            return;
        }

        if (MemberRequest::whereMemberId($member->id)->whereNull('approved_at')->exists()) {
            return;
        }

        DB::transaction(function () use ($member, $request) {
            if ($member->created_at->gte($request->created_at->copy()->subMinutes(5))) {
                User::where('member_id', $member->id)->whereNotNull('discord_id')->update(['member_id' => null]);
            }

            if (auth()->check()) {
                Note::create([
                    'type'      => 'misc',
                    'body'      => 'Recruitment withdrawn: the member request was deleted before approval.',
                    'author_id' => auth()->id(),
                    'member_id' => $member->id,
                ]);
            }

            $member->recordActivity(ActivityType::REMOVED, ['reason' => 'Recruitment withdrawn']);
            $member->reset();
        });
    }
}
