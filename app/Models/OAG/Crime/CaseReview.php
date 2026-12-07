<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class CaseReview extends Model
{
    use SoftDeletes;
    
    protected $table = 'case_reviews';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'case_id',
        'evidence_status',
        'review_date',
        'created_by',
        'updated_by',
        'action_type',        // New field to track review action
        'new_lawyer_id',      // Stores the new assigned lawyer (if reallocated)
        'reallocation_reason',// Stores reason for reassignment
       'offence_particulars',
        'date_file_closed',   // Add this field
        'reason_for_closure_id', // Add this field
        'closure_decision',
        'recommendation',
        'progress_notes',     // "Still reviewing": the lawyer's notes so far
        'draft_offences',     // ...and charges typed so far, not yet on the case
        'dpp_status',
        'dpp_comments',
        'dpp_reviewed_by',
        'dpp_reviewed_at',
        'registry_recorded_at',
        'registry_recorded_by',
        'returned_to_police_at',
        'returned_to_police_by',
    ];

    /** Working notes, for the review form only - not for lists. */
    protected $hidden = ['progress_notes', 'draft_offences'];

    protected $casts = ['draft_offences' => 'array'];

    /**
     * The draft to store with a review: notes and charges so far while "Still
     * reviewing"; once there is a finding the charges go on the case instead
     * (the notes are kept in case the review is reopened).
     */
    public static function draftFrom(array $validated): array
    {
        if ($validated['evidence_status'] !== 'pending_review') {
            return ['draft_offences' => null];
        }

        $typed = array_values(array_filter(
            $validated['offences'] ?? [],
            fn ($row) => array_filter((array) $row, fn ($value) => trim((string) $value) !== '') !== []
        ));

        return ['progress_notes' => $validated['progress_notes'] ?? null, 'draft_offences' => $typed ?: null];
    }

    /** The lawyer's finding, as shown to users. */
    public const FINDINGS = [
        'pending_review' => 'Still reviewing',
        'sufficient_evidence' => 'Sufficient evidence',
        'insufficient_evidence' => 'Close the file',
        'returned_to_police' => 'More investigation needed',
    ];

    /** Why the file is not going to court, with any closure recommended; null when it is. */
    public function reasonSummary(): ?string
    {
        if (! in_array($this->evidence_status, ['insufficient_evidence', 'returned_to_police'], true)) {
            return null;
        }

        // Older reviews may hold a closure choice that does not belong to their finding.
        $closure = $this->evidence_status === 'insufficient_evidence'
            ? (['nfa' => 'No Further Action', 'nolle_prosequi' => 'Nolle Prosequi'][$this->closure_decision] ?? null)
            : null;
        $reason = ReasonsForClosure::withTrashed()->whereKey($this->reason_for_closure_id)->value('reason_description');

        return ($reason ?? 'Not recorded') . ($closure ? " (recommended closure: $closure)" : '');
    }

    public static function findingLabel(?string $evidenceStatus): string
    {
        return self::FINDINGS[$evidenceStatus] ?? ucfirst(str_replace('_', ' ', (string) $evidenceStatus));
    }

    /**
     * Default relationships to prevent N+1 queries.
     */
    protected $with = ['case', 'createdBy', 'updatedBy', 'newLawyer']; // Removed 'lawyer' from here

    /**
     * Relationships
     */
    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function newLawyer()
    {
        return $this->belongsTo(User::class, 'new_lawyer_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function dppReviewedBy()
    {
        return $this->belongsTo(User::class, 'dpp_reviewed_by');
    }

    public function registryRecordedBy()
    {
        return $this->belongsTo(User::class, 'registry_recorded_by');
    }

    public function returnedToPoliceBy()
    {
        return $this->belongsTo(User::class, 'returned_to_police_by');
    }

    /**
     * Accessors & Mutators
     */
    public function getReviewNotesAttribute($value)
    {
        return ucfirst($value ?? ''); // Handles null values safely
    }
}
