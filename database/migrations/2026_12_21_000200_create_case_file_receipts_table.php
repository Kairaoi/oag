<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Light "the physical file reached here" confirmations. The custody timeline
 * itself is derived from the workflow (allocation, submission, dispatch, etc.);
 * this table only records the human check that the paper folder actually arrived
 * at a given step, so the system can flag where paper and record disagree.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_file_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->onDelete('cascade');
            // Which workflow step this confirms, e.g. "allocated" or "filed_court:12".
            $table->string('step_key');
            // Where the file was confirmed to be, for display (Lawyer, DPP, Court…).
            $table->string('location')->nullable();
            $table->foreignId('confirmed_by')->constrained('users');
            $table->date('confirmed_at');
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
            $table->softDeletes();

            // One confirmation per step of a case.
            $table->unique(['case_id', 'step_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_file_receipts');
    }
};
