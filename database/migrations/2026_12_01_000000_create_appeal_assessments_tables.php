<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grounds-for-appeal assessment, made after a judgment/ruling is issued.
 *
 * The lawyer assigned to the case studies the judgment (and transcript, which
 * may be obtained from the court or treated as part of the judgment) with a
 * senior lawyer's help and records whether there are grounds to appeal. The
 * HOD reviews it and the AG gives the final confirmation. If the AG confirms
 * there are no grounds, the case is closed. If there are, the grounds are what
 * gets filed with the higher court, and once the appeal is decided the overall
 * outcome and the court's finding/principles on each ground are recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appeal_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases');
            $table->foreignId('court_case_id')->unique()->constrained('court_cases');

            // Lawyer's assessment
            $table->foreignId('lawyer_id')->constrained('users');
            $table->foreignId('senior_lawyer_id')->nullable()->constrained('users');
            $table->boolean('has_grounds');
            $table->date('judgment_reviewed_date')->nullable();
            $table->string('transcript_status', 30)->nullable();
            $table->text('assessment_notes')->nullable();

            // pending_hod -> pending_ag -> confirmed, or -> returned (back to the lawyer)
            $table->string('status', 20)->default('pending_hod')->index();

            // Head of Department review
            $table->foreignId('hod_id')->nullable()->constrained('users');
            $table->string('hod_decision', 20)->nullable();
            $table->text('hod_comments')->nullable();
            $table->timestamp('hod_decided_at')->nullable();

            // Attorney General final confirmation
            $table->foreignId('ag_id')->nullable()->constrained('users');
            $table->string('ag_decision', 20)->nullable();
            $table->text('ag_comments')->nullable();
            $table->timestamp('ag_decided_at')->nullable();

            // Result of the appeal, recorded after the higher court rules
            $table->string('appeal_outcome', 30)->nullable();
            $table->date('appeal_outcome_date')->nullable();
            $table->text('appeal_outcome_notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('appeal_assessment_grounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appeal_assessment_id')->constrained('appeal_assessments')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->text('ground');

            // Recorded after the appeal judgment is issued
            $table->string('court_finding', 30)->nullable();
            $table->text('court_principles')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appeal_assessment_grounds');
        Schema::dropIfExists('appeal_assessments');
    }
};
