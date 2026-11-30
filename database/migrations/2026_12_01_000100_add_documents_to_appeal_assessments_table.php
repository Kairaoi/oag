<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional copies of the judgment and transcript the lawyer studied, so the
 * HOD and AG can read the same documents. Stored on the private "local" disk
 * (storage/app) and served only through an authenticated download route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appeal_assessments', function (Blueprint $table) {
            $table->string('judgment_file_path')->nullable()->after('assessment_notes');
            $table->string('judgment_file_name')->nullable()->after('judgment_file_path');
            $table->string('transcript_file_path')->nullable()->after('judgment_file_name');
            $table->string('transcript_file_name')->nullable()->after('transcript_file_path');
        });
    }

    public function down(): void
    {
        Schema::table('appeal_assessments', function (Blueprint $table) {
            $table->dropColumn(['judgment_file_path', 'judgment_file_name', 'transcript_file_path', 'transcript_file_name']);
        });
    }
};
