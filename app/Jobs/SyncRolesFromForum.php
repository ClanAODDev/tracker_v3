<?php

namespace App\Jobs;

use App\AOD\ClanForumPermissions;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SyncRolesFromForum implements ShouldQueue
{
    use Queueable;

    private const int MIN_CHECKED_FOR_SAFETY_STOP = 10;

    public function handle(ClanForumPermissions $permissions): void
    {
        $users = User::query()
            ->whereIn('role', [Role::OFFICER->value, Role::SENIOR_LEADER->value, Role::ADMIN->value])
            ->whereHas('member', fn ($member) => $member->where('division_id', '>', 0))
            ->with('member')
            ->get();

        $changes   = collect();
        $unchecked = 0;

        foreach ($users as $user) {
            $groups = $permissions->groupsFor($user->member->clan_id);

            if ($groups === null) {
                $unchecked++;

                continue;
            }

            $expected = $permissions->roleForGroups($groups);

            if ($expected !== $user->role) {
                $changes->push(['user' => $user, 'groups' => $groups, 'to' => $expected]);
            }
        }

        $checked = $users->count() - $unchecked;

        if ($checked >= self::MIN_CHECKED_FOR_SAFETY_STOP && $changes->count() > $checked / 2) {
            Log::warning('Skipped forum role sync: most checked accounts would change, which points to a forum problem', [
                'checked' => $checked,
                'changes' => $changes->count(),
            ]);

            return;
        }

        foreach ($changes as $change) {
            $user = $change['user'];

            Log::info('Role synced from forum groups', [
                'user_id' => $user->id,
                'name'    => $user->name,
                'from'    => $user->role->slug(),
                'to'      => $change['to']->slug(),
            ]);

            $user->member->update(['groups' => $change['groups']]);
            $user->assignRole($change['to']);
        }

        Log::info('Forum role sync finished', [
            'checked'   => $checked,
            'unchecked' => $unchecked,
            'changed'   => $changes->count(),
        ]);
    }
}
