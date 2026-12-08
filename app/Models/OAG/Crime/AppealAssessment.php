<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Grounds-for-appeal assessment for a court case whose judgment has been
 * issued. See the create_appeal_assessments_tables migration for the workflow.
 */
class AppealAssessment extends Model
{
    use Concerns\HasTrialRound;

    protected $table = 'appeal_assessments';

    public const STATUS_PENDING_HOD = 'pending_hod';
    public const STATUS_PENDING_AG = 'pending_ag';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_CONFIRMED = 'confirmed';
    // Procedure 16(1): the AG advises an appeal on a lost case; the DPP then
    // passes the file to the assigned lawyer (16(2)), which confirms it.
    public const STATUS_ADVISED = 'advised_by_ag';

    /** Not finished yet: blocks closing / returning the file. */
    public const OPEN_STATUSES = [self::STATUS_PENDING_HOD, self::STATUS_PENDING_AG, self::STATUS_RETURNED, self::STATUS_ADVISED];

    public const STATUSES = [
        self::STATUS_PENDING_HOD => 'Awaiting DPP review',
        self::STATUS_PENDING_AG => 'Awaiting AG confirmation',
        self::STATUS_RETURNED => 'Returned to lawyer',
        self::STATUS_CONFIRMED => 'Confirmed by AG',
        self::STATUS_ADVISED => 'AG advised appeal — with DPP',
    ];

    public const TRANSCRIPT_STATUSES = [
        'obtained' => 'Obtained from the court',
        'part_of_judgment' => 'Treated as part of the judgment',
        'requested' => 'Requested from the court',
        'not_available' => 'Not available',
    ];

    // Uploadable documents: form field => [path column, original-name column]
    public const DOCUMENTS = [
        'judgment' => ['judgment_file_path', 'judgment_file_name'],
        'transcript' => ['transcript_file_path', 'transcript_file_name'],
    ];

    public const OUTCOMES = [
        'allowed' => 'Appeal allowed',
        'partly_allowed' => 'Appeal partly allowed',
        'dismissed' => 'Appeal dismissed',
        'withdrawn' => 'Appeal withdrawn',
    ];

    protected $fillable = [
        'case_id',
        'court_case_id',
        'lawyer_id',
        'senior_lawyer_id',
        'has_grounds',
        'judgment_reviewed_date',
        'transcript_status',
        'assessment_notes',
        'judgment_file_path',
        'judgment_file_name',
        'transcript_file_path',
        'transcript_file_name',
        'status',
        'hod_id',
        'hod_decision',
        'hod_comments',
        'hod_decided_at',
        'ag_id',
        'ag_decision',
        'ag_comments',
        'ag_decided_at',
        'appeal_outcome',
        'appeal_outcome_date',
        'appeal_outcome_notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'has_grounds' => 'boolean',
        'judgment_reviewed_date' => 'date',
        'hod_decided_at' => 'datetime',
        'ag_decided_at' => 'datetime',
        'appeal_outcome_date' => 'date',
    ];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'court_case_id');
    }

    public function grounds()
    {
        return $this->hasMany(AppealAssessmentGround::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lawyer()
    {
        return $this->belongsTo(User::class, 'lawyer_id');
    }

    public function seniorLawyer()
    {
        return $this->belongsTo(User::class, 'senior_lawyer_id');
    }

    public function hod()
    {
        return $this->belongsTo(User::class, 'hod_id');
    }

    public function ag()
    {
        return $this->belongsTo(User::class, 'ag_id');
    }

    /** Started by the AG's advice (procedure 16) rather than by the lawyer. */
    public function isAgAdvice(): bool
    {
        return $this->ag_decision === 'advised';
    }

    /** The AG decided not to appeal a lost case; the reason is in ag_comments. */
    public function isNoAppeal(): bool
    {
        return $this->ag_decision === 'no_appeal';
    }

    public function canRecordOutcome(): bool
    {
        return $this->status === self::STATUS_CONFIRMED && $this->has_grounds;
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->isNoAppeal() ? 'AG decided not to appeal' : self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
