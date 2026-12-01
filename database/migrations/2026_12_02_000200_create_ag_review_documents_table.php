<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several documents per submission round: draft charge(s), legal brief /
 * supporting documents, and the AG's signed charge. Each round keeps its
 * own copies, so earlier rounds stay as a record when files are revised.
 * The single *_file_path columns on ag_reviews are copied in and no longer
 * used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ag_review_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ag_review_id')->constrained('ag_reviews')->cascadeOnDelete();
            // charge | brief | signed_charge
            $table->string('type', 20);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index(['ag_review_id', 'type']);
        });

        foreach (DB::table('ag_reviews')->get() as $review) {
            foreach (['brief', 'charge', 'signed_charge'] as $type) {
                if ($review->{"{$type}_file_path"}) {
                    DB::table('ag_review_documents')->insert([
                        'ag_review_id' => $review->id,
                        'type' => $type,
                        'path' => $review->{"{$type}_file_path"},
                        'original_name' => $review->{"{$type}_file_name"} ?: basename($review->{"{$type}_file_path"}),
                        'uploaded_by' => $type === 'signed_charge' ? $review->updated_by : $review->submitted_by,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ag_review_documents');
    }
};
