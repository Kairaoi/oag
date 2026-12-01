<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lawyer's recommendation (prosecute / Magistrate's Court / further
 * investigation / closure) is decided in the Case Review, together with the
 * evidence finding. "Submit to DPP" then sends it with the brief and charge;
 * each submission keeps its own copy (ag_reviews.recommendation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_reviews', function (Blueprint $table) {
            $table->string('recommendation', 30)->nullable()->after('closure_decision');
        });
    }

    public function down(): void
    {
        Schema::table('case_reviews', function (Blueprint $table) {
            $table->dropColumn('recommendation');
        });
    }
};
