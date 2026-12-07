<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The PTC date printed on the notice; logging the notice also records
        // the hearing. Null on other notices and on those logged before this.
        Schema::table('court_notices', function (Blueprint $table) {
            $table->date('hearing_date')->nullable()->after('notice_details');
        });

        // Who was last reminded of this hearing, so nobody is reminded twice
        // but a newly allocated lawyer still is.
        Schema::table('court_hearings', function (Blueprint $table) {
            $table->foreignId('reminded_lawyer_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('court_hearings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reminded_lawyer_id');
        });
        Schema::table('court_notices', function (Blueprint $table) {
            $table->dropColumn('hearing_date');
        });
    }
};
