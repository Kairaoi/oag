<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Comments on a submission's attached document (draft charge, brief, ...),
 * written by the lawyer, DPP or AG while reviewing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ag_review_document_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ag_review_document_id')->constrained('ag_review_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ag_review_document_comments');
    }
};
