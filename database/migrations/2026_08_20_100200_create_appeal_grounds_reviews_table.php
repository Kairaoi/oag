<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * After a lost court case, the AG advises DPP whether OAG has grounds to
     * appeal — a separate decision from ag_reviews (which approves the
     * original charge), so it gets its own table following the same shape.
     */
    public function up(): void
    {
        Schema::create('appeal_grounds_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('court_case_id')->constrained('court_cases')->onDelete('cascade');
            $table->foreignId('case_id')->constrained('cases')->onDelete('cascade');
            $table->enum('ag_decision', ['pending', 'grounds_exist', 'no_grounds'])->default('pending');
            $table->text('ag_comments')->nullable();
            $table->date('decision_date')->nullable();
            $table->foreignId('submitted_by')->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['court_case_id', 'ag_decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appeal_grounds_reviews');
    }
};
