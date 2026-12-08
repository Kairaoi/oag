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
        $decided = $this->decidedAppeal();

        return $this->status === self::STATUS_CONFIRMED && $this->has_grounds
            && $decided && $decided->appeal_status !== 'withdrawn' && $this->groundsToRecord()->isNotEmpty();
    }

    /** Grounds whose finding may be typed: all of them, but on a closed case only those still missing one. */
    public function groundsToRecord(): \Illuminate\Support\Collection
    {
        return $this->case?->status === 'closed' ? $this->grounds->whereNull('court_finding') : $this->grounds;
    }

    /** The Republic's appeal on these grounds, at the highest court that has decided it. */
    public function decidedAppeal(): AppealDetail|CourtOfAppeal|null
    {
        $own = fn (string $model) => $model::where('case_id', $this->case_id)->where('retrial_id', $this->retrial_id)->latest('id');
        $appeals = $own(AppealDetail::class)->where('filing_date_source', 'court')->get();

        // After the Republic's High Court appeal, either side may have gone further.
        return $own(CourtOfAppeal::class)->whereNotNull('judgment_delivered_date')
                ->when($appeals->isEmpty(), fn ($q) => $q->where('filing_date_source', 'court'))->first()
            ?? $appeals->first(fn ($a) => $a->judgment_delivered_date || in_array($a->appeal_status, \App\Support\CaseResult::FAILED_APPEAL, true));
    }

    /**
     * The finding that, given on every ground, does not fit the result of the
     * Republic's appeal, with the warning to show: [finding, warning]. It can
     * still be right, so it never stops anyone saving.
     */
    public function unlikelyFinding(): ?array
    {
        $appeal = $this->decidedAppeal();

        return $appeal?->filing_date_source !== 'court' ? null : match (\App\Support\AppealResult::of($appeal)) {
            'lose' => ['upheld', 'The appeal was lost, but every ground is upheld (the court agreed). Is this right?'],
            'win' => ['rejected', 'The appeal was won, but every ground is rejected (the court did not agree). Is this right?'],
            'retrial' => ['rejected', 'A new trial was ordered, but every ground is rejected (the court did not agree). Is this right?'],
            default => null,
        };
    }

    /** The result typed on that appeal, in words. */
    public function appealResult(): ?string
    {
        $appeal = $this->decidedAppeal();
        if (! $appeal) {
            return null;
        }
        $result = ['dismissed' => 'Dismissed', 'withdrawn' => 'Withdrawn'][$appeal->appeal_status]
            ?? CourtOfAppeal::OUTCOMES[$appeal->court_outcome] ?? 'Decided';

        return ($appeal instanceof CourtOfAppeal ? 'Court of Appeal' : 'High Court') . ': ' . $result
            . ($appeal->judgment_delivered_date ? ', ' . \Carbon\Carbon::parse($appeal->judgment_delivered_date)->format('j M Y') : '');
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->isNoAppeal() ? 'AG decided not to appeal' : self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
