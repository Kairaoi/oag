<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Criminal Prosecution Division procedure, steps 5-12:
 * - every submission now goes lawyer -> DPP -> AG (ag_reviews.status), with
 *   the lawyer's recommendation deciding what an AG approval leads to;
 * - the brief, draft charge and AG-signed charge can be attached;
 * - the Registry records every file it returns to the Police.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ag_reviews', function (Blueprint $table) {
            // pending_dpp | pending_ag | returned_by_ag | returned | approved.
            // Nullable: a row without it is read from ag_decision (see
            // AgReview::EFFECTIVE_STATUS_SQL), so older rows keep working.
            $table->string('status', 20)->nullable()->after('submission_notes')->index();
            // prosecute | magistrates_police | further_investigation | closure
            $table->string('recommendation', 30)->nullable()->after('status');

            $table->foreignId('dpp_id')->nullable()->after('recommendation')->constrained('users');
            $table->text('dpp_comments')->nullable()->after('dpp_id');
            $table->dateTime('dpp_decided_at')->nullable()->after('dpp_comments');
            $table->date('forwarded_to_ag_at')->nullable()->after('dpp_decided_at');

            $table->date('charge_signed_at')->nullable()->after('ag_comments');

            foreach (['brief', 'charge', 'signed_charge'] as $doc) {
                $table->string("{$doc}_file_path")->nullable();
                $table->string("{$doc}_file_name")->nullable();
            }
        });

        // Existing submissions went straight to the AG under the old flow.
        DB::table('ag_reviews')->update([
            'recommendation' => 'prosecute',
            'status' => DB::raw("CASE ag_decision WHEN 'approved' THEN 'approved' WHEN 'rejected' THEN 'returned' ELSE 'pending_ag' END"),
        ]);

        Schema::create('police_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->onDelete('cascade');
            $table->foreignId('ag_review_id')->nullable()->constrained('ag_reviews');
            // further_investigation | closure | magistrates_police
            $table->string('reason', 30);
            $table->date('date_returned');
            $table->string('received_by')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('returned_by')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['case_id', 'date_returned']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('police_returns');

        Schema::table('ag_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dpp_id');
            $table->dropColumn([
                'status', 'recommendation', 'dpp_comments', 'dpp_decided_at', 'forwarded_to_ag_at', 'charge_signed_at',
                'brief_file_path', 'brief_file_name', 'charge_file_path', 'charge_file_name',
                'signed_charge_file_path', 'signed_charge_file_name',
            ]);
        });
    }
};
