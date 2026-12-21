<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A confirmation that the physical case file actually reached a workflow step.
 * The custody timeline is derived from the workflow; this is the one manual
 * touch — a light check that the paper folder is where the record says it is.
 */
class CaseFileReceipt extends Model
{
    use SoftDeletes;

    protected $table = 'case_file_receipts';

    protected $fillable = [
        'case_id',
        'step_key',
        'location',
        'confirmed_by',
        'confirmed_at',
        'notes',
    ];

    protected $casts = [
        'confirmed_at' => 'date',
    ];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
