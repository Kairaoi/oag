<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Procedure step 10: the AG signs the charge in the system when approving a
 * prosecution. The signature image is kept with the decision (and printed on
 * the charge), and the AG's last signature is remembered for next time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ag_reviews', function (Blueprint $table) {
            $table->string('ag_signature_path')->nullable()->after('charge_signed_at');
            $table->foreignId('ag_signed_by')->nullable()->after('ag_signature_path')->constrained('users')->nullOnDelete();
            $table->timestamp('ag_signed_at')->nullable()->after('ag_signed_by');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('signature_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ag_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ag_signed_by');
            $table->dropColumn(['ag_signature_path', 'ag_signed_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('signature_path');
        });
    }
};
