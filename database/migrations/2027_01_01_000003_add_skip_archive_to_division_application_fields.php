<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string NAME_QUESTION = '/\\b(in[\\s-]?game|character)(\'s)?[\\s-]*(name|handle|id|tag)\\b|\\bgamer[\\s-]?tag\\b/i';

    public function up(): void
    {
        Schema::table('division_application_fields', function (Blueprint $table) {
            $table->boolean('skip_archive')->default(false)->after('allow_other');
        });

        $ids = DB::table('division_application_fields')
            ->pluck('label', 'id')
            ->filter(fn (string $label) => preg_match(self::NAME_QUESTION, html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5)) === 1)
            ->keys();

        DB::table('division_application_fields')->whereIn('id', $ids)->update(['skip_archive' => true]);
    }

    public function down(): void
    {
        Schema::table('division_application_fields', function (Blueprint $table) {
            $table->dropColumn('skip_archive');
        });
    }
};
