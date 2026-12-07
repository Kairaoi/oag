<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registry Dispatch previously only recorded that OAG filed the signed
 * charge with the Court — nothing tracked the other half of the loop: the
 * Registry collecting the stamped copy back from Court and handing it on
 * to the responsible lawyer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registry_dispatches', function (Blueprint $table) {
            $table->timestamp('copy_returned_at')->nullable()->after('dispatched_to');
            $table->timestamp('given_to_lawyer_at')->nullable()->after('copy_returned_at');
        });
    }

    public function down(): void
    {
        Schema::table('registry_dispatches', function (Blueprint $table) {
            $table->dropColumn(['copy_returned_at', 'given_to_lawyer_at']);
        });
    }
};
