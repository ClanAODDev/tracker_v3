<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('pending_division_id')->nullable()->after('member_id');
            $table->foreign('pending_division_id')->references('id')->on('divisions')->nullOnDelete();
        });

        DB::table('users')
            ->join('division_applications', 'division_applications.user_id', '=', 'users.id')
            ->whereNull('users.member_id')
            ->update(['users.pending_division_id' => DB::raw('division_applications.division_id')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['pending_division_id']);
            $table->dropColumn('pending_division_id');
        });
    }
};
