<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Court notices (PTC dates, hearing notices, etc.) don't arrive at OAG
 * directly — the Court leaves them in OAG's pigeon hole at the High Court,
 * the driver collects it and brings it to the Registry, and the Registry
 * then hands it on to the case's responsible lawyer. This table is the
 * digital record of that physical handoff chain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('court_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->onDelete('cascade');

            // Free text, not an enum — PTC is the common case but the
            // pigeon hole carries any kind of court correspondence.
            $table->string('notice_type')->default('PTC');
            $table->text('notice_details')->nullable();

            // When the Registry logged it as collected from the pigeon hole.
            $table->timestamp('received_at');
            $table->foreignId('received_by')->constrained('users');

            // When the Registry actually handed it to the lawyer — not
            // always the same moment as receipt, so tracked separately.
            $table->timestamp('given_to_lawyer_at')->nullable();
            $table->foreignId('given_to_lawyer_by')->nullable()->constrained('users');

            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['case_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('court_notices');
    }
};
