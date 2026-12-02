<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * charged_by_officer (added in 2026_08_25_090000) asked whoever files the
 * brief to manually type the informant's name — redundant, since the
 * allocated lawyer already is who's charging the case on the Information
 * document. Dropped in favour of reading case.lawyer directly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('charged_by_officer');
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->string('charged_by_officer')->nullable()->after('case_name');
        });
    }
};
