<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rank_actions', function (Blueprint $table) {
            $table->timestamp('acceptance_sent_at')->nullable()->after('declined_at');
            $table->timestamp('acceptance_expiry_notified_at')->nullable()->after('acceptance_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('rank_actions', function (Blueprint $table) {
            $table->dropColumn(['acceptance_sent_at', 'acceptance_expiry_notified_at']);
        });
    }
};
