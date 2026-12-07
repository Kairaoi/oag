<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A file returned to the Police for further investigation stays open at the
 * OAG ("Waiting for Police") until the Registry records that it came back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('police_returns', function (Blueprint $table) {
            $table->date('received_back_at')->nullable()->after('notes');
            $table->foreignId('received_back_by')->nullable()->after('received_back_at')->constrained('users');
            $table->text('received_back_notes')->nullable()->after('received_back_by');
        });
    }

    public function down(): void
    {
        Schema::table('police_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('received_back_by');
            $table->dropColumn(['received_back_at', 'received_back_notes']);
        });
    }
};
