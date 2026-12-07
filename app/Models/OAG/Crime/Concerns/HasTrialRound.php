<?php

namespace App\Models\OAG\Crime\Concerns;

/** retrial_id: the new trial that replaced this record's round (App\Support\NewTrial). */
trait HasTrialRound
{
    /** Leaves out an earlier trial, and its appeals, replaced by a new trial. */
    public function scopeCurrentRound($query)
    {
        return $query->whereNull($this->qualifyColumn('retrial_id'));
    }
}
