<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An appeal can no longer be filed by whichever lawyer owned the
     * original case on their own initiative — DPP now allocates who
     * handles it, same shape as cases.lawyer_id/date_of_allocation/
     * allocated_by.
     */
    public function up(): void
    {
        Schema::table('appeal_details', function (Blueprint $table) {
            $table->foreignId('allocated_to')->nullable()->constrained('users')->after('case_id');
            $table->foreignId('allocated_by')->nullable()->constrained('users')->after('allocated_to');
            $table->timestamp('allocated_at')->nullable()->after('allocated_by');
        });
    }

    public function down(): void
    {
        Schema::table('appeal_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('allocated_to');
            $table->dropConstrainedForeignId('allocated_by');
            $table->dropColumn('allocated_at');
        });
    }
};
