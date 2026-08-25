<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fields needed to render the Registry Dispatch Certificate as the real
 * "Information by the Attorney-General" charge document filed in court —
 * previously the app only had one offence_particulars blob per case review
 * (not per count) and no statute/section reference or informant name at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_offence', function (Blueprint $table) {
            // e.g. "section 135 (1) of the Penal Code, Cap 67" — the
            // "contrary to ..." clause under each count's Statement of Offence.
            $table->string('statute_reference')->nullable()->after('is_domestic_violence');

            // The count-specific "Particular of Offence" narrative — who,
            // when, where, how. Distinct from case_reviews.offence_particulars,
            // which is a single free-text summary of the whole brief, not
            // one particular per charged offence.
            $table->text('particulars')->nullable()->after('statute_reference');
        });

        Schema::table('cases', function (Blueprint $table) {
            // The investigating/reporting police officer who laid the
            // charge — "Charged by: ..." on the Information document.
            // Free text (not a users/foreign-key relation) since police
            // officers aren't OAG system users.
            $table->string('charged_by_officer')->nullable()->after('case_name');
        });
    }

    public function down(): void
    {
        Schema::table('case_offence', function (Blueprint $table) {
            $table->dropColumn(['statute_reference', 'particulars']);
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('charged_by_officer');
        });
    }
};
