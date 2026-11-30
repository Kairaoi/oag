<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Record who closed a case, when and why. Until now a case could only be
 *    closed by a review (insufficient evidence), whose details live on
 *    case_reviews; a matter that ran its full course through court/appeal
 *    stayed 'accepted' forever. These columns back the HOD "Close case"
 *    action and the AG "no grounds for appeal" closure.
 *
 * 2. Drop the 'reviewed', 'appealed' and 'courtcased' values from
 *    cases.status. Nothing in the code ever sets them (progress is derived
 *    from related records instead); any stray rows are mapped to 'accepted',
 *    which is what the rest of the workflow expects for an active case.
 */
return new class extends Migration
{
    private const KEPT = "'pending','accepted','rejected','reallocated','allocated','closed'";
    private const ORIGINAL = "'pending','accepted','rejected','reallocated','allocated','closed','reviewed','appealed','courtcased'";

    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->date('closed_at')->nullable()->after('status');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users');
            $table->text('closure_notes')->nullable()->after('closed_by');
        });

        DB::table('cases')->whereIn('status', ['reviewed', 'appealed', 'courtcased'])->update(['status' => 'accepted']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE cases MODIFY status ENUM(' . self::KEPT . ") NOT NULL DEFAULT 'pending'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE cases MODIFY status ENUM(' . self::ORIGINAL . ") NOT NULL DEFAULT 'pending'");
        }

        Schema::table('cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['closed_at', 'closure_notes']);
        });
    }
};
