<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The Registry's record of a criminal case file returned to the Police
 * (procedure steps 11 and 12): for further investigation, on closure, or for
 * the Police to prosecute in the Magistrate's Court. Recording it closes
 * the file at the OAG, except for further investigation: that file stays open
 * ("Waiting for Police") until the Registry records that it came back.
 */
class PoliceReturn extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'case_id', 'ag_review_id', 'court_case_id', 'reason', 'date_returned', 'received_by', 'notes',
        'received_back_at', 'received_back_by', 'received_back_notes',
        'returned_by', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'date_returned' => 'date',
        'received_back_at' => 'date',
    ];

    public const FURTHER_INVESTIGATION = 'further_investigation';

    public const REASONS = [
        'further_investigation' => 'Further investigation',
        'closure' => 'File closed',
        'magistrates_police' => "Police to prosecute in the Magistrate's Court",
        // Procedure 15(1): a won case's file goes back to the Police.
        'judgment_won' => 'Case won - file returned after judgment',
    ];

    /** The permission each kind of return needs (all held by the Registrar). */
    public const PERMISSION_BY_REASON = [
        'further_investigation' => 'RecordClosure:Case',
        'closure' => 'RecordClosure:Case',
        'magistrates_police' => 'ReturnMagistratesReferral:Case',
        'judgment_won' => 'RecordCourtCaseClosure:Case',
    ];

    public const PERMISSIONS = ['RecordClosure:Case', 'ReturnMagistratesReferral:Case', 'RecordCourtCaseClosure:Case'];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function agReview()
    {
        return $this->belongsTo(AgReview::class, 'ag_review_id');
    }

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'court_case_id');
    }

    public function returnedBy()
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function receivedBackBy()
    {
        return $this->belongsTo(User::class, 'received_back_by');
    }

    /** The Police still have the file and are expected to send it back. */
    public function isAwaitingPolice(): bool
    {
        return $this->reason === self::FURTHER_INVESTIGATION && $this->received_back_at === null;
    }

    /** Whoever may record this kind of return may also complete its record. */
    public function canBeRecordedBy(User $user): bool
    {
        return $user->can(self::PERMISSION_BY_REASON[$this->reason] ?? 'RecordClosure:Case');
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
