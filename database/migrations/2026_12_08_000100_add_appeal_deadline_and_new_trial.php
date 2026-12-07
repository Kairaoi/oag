<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The last day to appeal a judgment, and new trials. When an appeal court
 * orders a new trial, a new court_cases row is made for it, and the rows of
 * the earlier trial and its appeals point to it (retrial_id): they stay on
 * record but no longer decide where the case stands. See App\Support\NewTrial.
 */
return new class extends Migration
{
    private const TABLES = ['court_cases', 'appeal_details', 'court_of_appeals', 'appeal_notices', 'appeal_assessments'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('retrial_id')->nullable()->constrained('court_cases')->nullOnDelete();
            });
        }
        Schema::table('court_cases', function (Blueprint $table) {
            $table->date('appeal_deadline')->nullable();
            // The deadline people were last reminded of, so a changed one is reminded again.
            $table->date('appeal_reminded_for')->nullable();
        });
        foreach (['appeal_details', 'court_of_appeals'] as $name) {
            DB::statement("ALTER TABLE {$name} MODIFY court_outcome ENUM('win','lose','retrial') NULL");
        }
    }

    public function down(): void
    {
        foreach (['appeal_details', 'court_of_appeals'] as $name) {
            DB::table($name)->where('court_outcome', 'retrial')->update(['court_outcome' => null]);
            DB::statement("ALTER TABLE {$name} MODIFY court_outcome ENUM('win','lose') NULL");
        }
        Schema::table('court_cases', fn (Blueprint $table) => $table->dropColumn(['appeal_deadline', 'appeal_reminded_for']));
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('retrial_id'));
        }
    }
};
