<?php

namespace App\AOD;

use App\Enums\ForumGroup;
use App\Enums\Role;
use App\Services\ForumProcedureService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClanForumPermissions
{
    public function __construct(
        protected ForumProcedureService $procedureService
    ) {}

    public function handleAccountRoles(int $clanForumId, ?array $groupIds = null): void
    {
        if (empty($groupIds)) {
            $data = $this->procedureService->getUser($clanForumId);

            if (! $data) {
                $cached = auth()->user()->member?->groups;

                if (empty($cached)) {
                    Log::warning("Role sync skipped for clan ID {$clanForumId}: forum lookup failed and no cached groups.");

                    return;
                }

                Log::warning("Role sync for clan ID {$clanForumId} falling back to cached groups.");
                $groupIds = $cached;
            } else {
                $groupIds = array_merge([$data->usergroupid], explode(',', $data->membergroupids));
            }
        }

        $user = auth()->user();
        $user->member?->update(['groups' => $groupIds]);

        $newRole = $this->roleForGroups($groupIds);

        if ($user->role !== $newRole) {
            $this->assignRole($newRole);
        }
    }

    public function roleForGroups(array $groupIds): Role
    {
        $officerRoleIds = DB::table('divisions')
            ->select('officer_role_id')
            ->where('active', true)
            ->whereNotNull('officer_role_id')
            ->where('officer_role_id', '!=', 0)
            ->pluck('officer_role_id')
            ->toArray();

        return match (true) {
            $this->inGroup($groupIds, [ForumGroup::BANNED->value])      => Role::BANNED,
            $this->inGroup($groupIds, [ForumGroup::ADMIN->value])       => Role::ADMIN,
            $this->inGroup($groupIds, ForumGroup::seniorLeaderGroups()) => Role::SENIOR_LEADER,
            $this->inGroup($groupIds, $officerRoleIds)                  => Role::OFFICER,
            default                                                     => Role::MEMBER,
        };
    }

    /**
     * @return list<int>|null
     */
    public function groupsFor(int $clanForumId): ?array
    {
        $data = $this->procedureService->getUser($clanForumId);

        if (! $data) {
            return null;
        }

        return array_values(array_map(intval(...), array_filter(
            array_merge([$data->usergroupid], explode(',', (string) $data->membergroupids)),
            fn ($id) => $id !== '' && $id !== null,
        )));
    }

    private function inGroup(array $userGroups, array $targetGroups): bool
    {
        return ! empty(array_intersect($userGroups, $targetGroups));
    }

    private function assignRole(Role $role): void
    {
        $user = auth()->user();

        Log::info("Role {$role->slug()} granted to {$user->name} ({$user->id})");

        $user->assignRole($role);
    }
}
