<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a lawyer has so far on a review saved as "Still reviewing". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_reviews', function (Blueprint $table) {
            $table->text('progress_notes')->nullable();
            // JSON; text because the review list selects DISTINCT.
            $table->longText('draft_offences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('case_reviews', function (Blueprint $table) {
            $table->dropColumn(['progress_notes', 'draft_offences']);
        });
    }
};
