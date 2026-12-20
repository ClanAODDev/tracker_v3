<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('division_tags')
            ->whereNull('division_id')
            ->where('name', 'Compromised')
            ->exists();

        if (! $exists) {
            DB::table('division_tags')->insert([
                'division_id' => null,
                'name'        => 'Compromised',
                'visibility'  => 'public',
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('division_tags')
            ->whereNull('division_id')
            ->where('name', 'Compromised')
            ->delete();
    }
};
