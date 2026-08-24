<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * case_reviews becomes the "brief & charge" record in the new workflow.
     * evidence_status gains a third lawyer-facing classification
     * (triable_magistrates_court) alongside sufficient/insufficient —
     * returned_to_police is kept in the enum only so historical rows using
     * it don't break; the new UI stops offering it as a choice.
     *
     * The dpp_ columns capture the DPP's finalize/return-for-revision review
     * of the brief before it goes to the AG. The registry_recorded and
     * returned_to_police columns are the shared terminal fields for both
     * endings that hand the file back to Police — Registry does it for an
     * AG-approved insufficient-evidence closure, Law Clerk does it for an
     * AG-approved Magistrate's Court referral.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE case_reviews MODIFY evidence_status ENUM('pending_review', 'sufficient_evidence', 'insufficient_evidence', 'returned_to_police', 'triable_magistrates_court') NOT NULL DEFAULT 'pending_review'");

        Schema::table('case_reviews', function (Blueprint $table) {
            $table->enum('dpp_status', ['pending', 'finalized', 'returned_for_revision'])->default('pending')->after('evidence_status');
            $table->text('dpp_comments')->nullable()->after('dpp_status');
            $table->foreignId('dpp_reviewed_by')->nullable()->constrained('users')->after('dpp_comments');
            $table->timestamp('dpp_reviewed_at')->nullable()->after('dpp_reviewed_by');

            $table->timestamp('registry_recorded_at')->nullable()->after('date_file_closed');
            $table->foreignId('registry_recorded_by')->nullable()->constrained('users')->after('registry_recorded_at');
            $table->date('returned_to_police_at')->nullable()->after('registry_recorded_by');
            $table->foreignId('returned_to_police_by')->nullable()->constrained('users')->after('returned_to_police_at');
        });
    }

    public function down(): void
    {
        Schema::table('case_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dpp_reviewed_by');
            $table->dropColumn(['dpp_status', 'dpp_comments', 'dpp_reviewed_at']);

            $table->dropConstrainedForeignId('registry_recorded_by');
            $table->dropConstrainedForeignId('returned_to_police_by');
            $table->dropColumn(['registry_recorded_at', 'returned_to_police_at']);
        });

        DB::statement("ALTER TABLE case_reviews MODIFY evidence_status ENUM('pending_review', 'sufficient_evidence', 'insufficient_evidence', 'returned_to_police') NOT NULL DEFAULT 'pending_review'");
    }
};
