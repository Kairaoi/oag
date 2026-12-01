<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Criminal Prosecution Division procedure, steps 13-16:
 * - judgment copies to the AG and law librarian, recorded by the law clerk;
 * - a won case's file is returned to the Police by the Registry
 *   (police_returns.court_case_id, reason "judgment_won");
 * - an appeal by the accused is registered by the law clerk and allocated
 *   by the AG directly or through the DPP (appeal_notices).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('court_cases', function (Blueprint $table) {
            $table->date('judgment_copies_distributed_at')->nullable();
            $table->foreignId('judgment_copies_recorded_by')->nullable()->constrained('users');
        });

        Schema::table('police_returns', function (Blueprint $table) {
            $table->foreignId('court_case_id')->nullable()->after('ag_review_id')->constrained('court_cases');
        });

        Schema::create('appeal_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->onDelete('cascade');
            $table->foreignId('court_case_id')->nullable()->constrained('court_cases');
            $table->date('received_date');
            $table->text('notes')->nullable();
            // with_ag | with_dpp | allocated
            $table->string('status', 20)->default('with_ag')->index();
            $table->foreignId('registered_by')->constrained('users');

            $table->foreignId('ag_id')->nullable()->constrained('users');
            $table->dateTime('ag_actioned_at')->nullable();
            $table->text('ag_comments')->nullable();

            $table->foreignId('allocated_lawyer_id')->nullable()->constrained('users');
            $table->foreignId('allocated_by')->nullable()->constrained('users');
            $table->dateTime('allocated_at')->nullable();

            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appeal_notices');

        Schema::table('police_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('court_case_id');
        });

        Schema::table('court_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('judgment_copies_recorded_by');
            $table->dropColumn('judgment_copies_distributed_at');
        });
    }
};
