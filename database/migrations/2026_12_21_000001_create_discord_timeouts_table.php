<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discord_timeouts', function (Blueprint $table) {
            $table->id();
            $table->string('discord_id', 32)->unique();
            $table->timestamp('until')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_timeouts');
    }
};
