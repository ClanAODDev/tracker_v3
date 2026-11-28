<?php

use App\Enums\Ability;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string REASON = 'Advanced API scopes are admin-only by default; kept for senior leaders who manage API tokens';

    public function up(): void
    {
        $now = now();

        $tokenManagers = DB::table('users')
            ->where('role', Role::SENIOR_LEADER->value)
            ->whereIn('id', DB::table('user_abilities')->where('ability', Ability::ManageApiTokens->value)->select('user_id'))
            ->pluck('id');

        foreach ($tokenManagers as $userId) {
            $inserted = DB::table('user_abilities')->insertOrIgnore([
                'user_id'    => $userId,
                'ability'    => Ability::UseAdvancedApiScopes->value,
                'reason'     => self::REASON,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted) {
                DB::table('ability_audits')->insert([
                    'action' => 'user_granted', 'user_id' => $userId, 'ability' => Ability::UseAdvancedApiScopes->value, 'reason' => self::REASON, 'created_at' => $now,
                ]);
            }
        }

        $removed = DB::table('role_abilities')
            ->where('role', Role::SENIOR_LEADER->value)
            ->where('ability', Ability::UseAdvancedApiScopes->value)
            ->delete();

        if ($removed) {
            DB::table('ability_audits')->insert([
                'action' => 'role_revoked', 'role' => Role::SENIOR_LEADER->value, 'ability' => Ability::UseAdvancedApiScopes->value, 'reason' => self::REASON, 'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('role_abilities')->insertOrIgnore([
            'role' => Role::SENIOR_LEADER->value, 'ability' => Ability::UseAdvancedApiScopes->value, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_abilities')->where('reason', self::REASON)->delete();
    }
};
