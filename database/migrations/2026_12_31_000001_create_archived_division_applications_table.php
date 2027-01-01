<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archived_division_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('division_id')->nullable();
            $table->unsignedInteger('member_id')->nullable();
            $table->unsignedInteger('handle_id')->nullable();
            $table->string('handle_value')->nullable();
            $table->json('responses');
            $table->string('outcome', 20);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->foreign('division_id')->references('id')->on('divisions')->nullOnDelete();
            $table->foreign('member_id')->references('id')->on('members')->nullOnDelete();
            $table->foreign('handle_id')->references('id')->on('handles')->nullOnDelete();
            $table->index(['division_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_division_applications');
    }
};
