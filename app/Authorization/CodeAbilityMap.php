<?php

namespace App\Authorization;

use App\Enums\Ability;
use App\Enums\Role;
use App\Models\User;

class CodeAbilityMap implements AbilityMap
{
    public function __construct(private readonly RoleSource $roles) {}

    public function allows(User $user, Ability $ability): bool
    {
        $role = $this->roles->effectiveRole($user);

        return $role !== null && in_array($role, $this->rolesFor($ability), true);
    }

    public function rolesFor(Ability $ability): array
    {
        $admin   = Role::ADMIN;
        $senior  = Role::SENIOR_LEADER;
        $officer = Role::OFFICER;
        $banned  = Role::BANNED;

        return match ($ability) {
            Ability::AccessAdminPanel,
            Ability::ViewAdminPages,
            Ability::ImpersonateRoles,
            Ability::ImpersonateUsers,
            Ability::ManageUsers,
            Ability::ManageApiTokens,
            Ability::UseAdvancedApiScopes,
            Ability::ManageDivisions,
            Ability::ActAcrossDivisions,
            Ability::ManageAllUnits,
            Ability::ManageAllMembers,
            Ability::ManageAllTransfers,
            Ability::ImportHistory,
            Ability::ManageAllMemberRequests,
            Ability::ManageAllNotes,
            Ability::UseMasterSergeantNotes,
            Ability::ManageAllRankActions,
            Ability::OverrideRankActionRules,
            Ability::DemoteMembers,
            Ability::AutoApproveJuniorPromotions,
            Ability::ManageGlobalTags,
            Ability::GrantClanWideAwards,
            Ability::ManageAllTickets,
            Ability::ManagePermissions => [$admin],

            Ability::ViewLogs,
            Ability::ManageChristmasTheme,
            Ability::DeleteDivisions,
            Ability::DeleteAwards => [],

            Ability::SeeDivisionHealthAlerts,
            Ability::ApproveDivisionRankActions,
            Ability::RequestDivisionRankActions => [$admin, $senior],

            Ability::PromoteMembers => [$admin, $officer],

            Ability::ViewDivisionSettings,
            Ability::ManageUnits,
            Ability::ManageMembers,
            Ability::ClearActivityReminders,
            Ability::SeparateMembers,
            Ability::ViewAllActivity,
            Ability::ManageUnassignedMembers,
            Ability::ConductTraining,
            Ability::TransferMembers,
            Ability::ManageMemberRequests,
            Ability::DeleteApplications,
            Ability::EditLeaves,
            Ability::EditAnyNote,
            Ability::UseSeniorLeaderNotes,
            Ability::ManageMemberAwards,
            Ability::ApproveAwards,
            Ability::ManageDivisionTags,
            Ability::UseSeniorLeaderTags => [$admin, $senior],

            Ability::AccessModPanel,
            Ability::UseHelpDesk,
            Ability::ViewRecruitingGuide,
            Ability::PreviewApplicationForm,
            Ability::UseBulkMode,
            Ability::ViewUnits,
            Ability::ManageDivisionMembers,
            Ability::RemindInactiveMembers,
            Ability::ManagePartTimers,
            Ability::ViewTransfers,
            Ability::ViewRankActions,
            Ability::RequestAwards,
            Ability::AssignTags,
            Ability::UseOfficerTags => [$admin, $senior, $officer],

            Ability::Recruit,
            Ability::ViewMemberHistory,
            Ability::ViewDivisionActivity,
            Ability::ViewLeaves,
            Ability::CreateLeaves,
            Ability::ViewNotes,
            Ability::CreateNotes => [$admin, $senior, $officer, $banned],
        };
    }
}
