<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('court_cases', function (Blueprint $table) {
            $table->timestamp('returned_to_police_at')->nullable()->after('is_appealed');
            $table->foreignId('returned_to_police_by')->nullable()->constrained('users')->after('returned_to_police_at');
        });
    }

    public function down(): void
    {
        Schema::table('court_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('returned_to_police_by');
            $table->dropColumn('returned_to_police_at');
        });
    }
};
