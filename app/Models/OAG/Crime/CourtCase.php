<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class CourtCase extends Model
{
    use Concerns\HasTrialRound, HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'court_cases';

    /**
     * The primary key associated with the table.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = true;

    /**
     * The "type" of the auto-incrementing ID.
     *
     * @var string
     */
    protected $keyType = 'int';

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'case_id',
        'charge_file_dated',
        'high_court_case_number',
        'magistrate_court_case_number',
        'court_outcome',
        'judgment_delivered_date',
        'verdict',
        'decision_principle_established',
        'is_appealed',
        'appeal_deadline',
        'appeal_reminded_for',
        'judgment_copies_distributed_at',
        'judgment_copies_recorded_by',
        'returned_to_police_at',
        'returned_to_police_by',
        'created_by',
        'updated_by',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'charge_file_dated' => 'date',

        'judgment_delivered_date' => 'date',
        'is_appealed' => 'boolean',
        'appeal_deadline' => 'date',
        'appeal_reminded_for' => 'date',
        'judgment_copies_distributed_at' => 'date',
        'returned_to_police_at' => 'datetime',
    ];

    /**
     * Relationships
     */

    // Relation with the CriminalCase model
    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    // Relation with the User model for created by
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Relation with the User model for updated by
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // Grounds-for-appeal assessment made after this court case's judgment
    public function appealAssessment()
    {
        return $this->hasOne(AppealAssessment::class, 'court_case_id');
    }

    /** Values the court case form accepts (CourtCaseUpdateRequest). */
    public const VERDICTS = [
        'guilty' => 'Guilty',
        'not_guilty' => 'Not guilty',
        'dismissed' => 'Dismissed',
        'withdrawn' => 'Withdrawn',
        'other' => 'Other',
    ];

    /** Verdicts the accused has nothing to appeal against. */
    public const NOT_AGAINST_ACCUSED = ['not_guilty', 'dismissed', 'withdrawn'];

    public const OUTCOMES = [
        'win' => 'Won',
        'lose' => 'Lost',
    ];

    /** The outcome a verdict implies for the prosecution, if any. */
    public const OUTCOME_FOR_VERDICT = [
        'guilty' => 'win',
        'not_guilty' => 'lose',
        'dismissed' => 'lose',
    ];

    /**
     * The prosecution outcome a verdict dictates, or null when the verdict
     * leaves it open (Withdrawn, Other) or there is no verdict yet.
     */
    public static function impliedOutcome(?string $verdict): ?string
    {
        return self::OUTCOME_FOR_VERDICT[$verdict] ?? null;
    }

    /** Last day to appeal: the date recorded for it, or the usual number of days. */
    public static function appealDeadline($judgmentDate, $recorded = null): ?\Carbon\Carbon
    {
        if (! $judgmentDate) {
            return null;
        }

        return $recorded ? \Carbon\Carbon::parse($recorded)->startOfDay()
            : \Carbon\Carbon::parse($judgmentDate)->startOfDay()->addDays((int) config('crime.appeal_days', 30));
    }

    /** Null when there is nothing to appeal yet, or the charge was withdrawn. */
    public function lastDayToAppeal(): ?\Carbon\Carbon
    {
        return $this->verdict === 'withdrawn' ? null : self::appealDeadline($this->judgment_delivered_date, $this->appeal_deadline);
    }

    public const APPEAL_COURTS = ['high_court' => 'High Court', 'court_of_appeal' => 'Court of Appeal'];

    /**
     * Where a judgment is appealed: the Magistrate's Court's in the High
     * Court, the High Court's in the Court of Appeal. The court case number
     * says which court it was; without one, the court the charge was sent to.
     */
    public static function appealCourt(?string $highCourtNumber, ?string $magistrateNumber, ?string $dispatchedTo): string
    {
        $magistrates = ! $highCourtNumber && ($magistrateNumber || stripos((string) $dispatchedTo, 'magistrate') !== false);

        return $magistrates ? 'high_court' : 'court_of_appeal';
    }

    /** Days from today in Tarawa to a deadline; negative once it has passed. */
    public static function daysLeft(\Carbon\CarbonInterface $deadline): int
    {
        return (int) \Carbon\Carbon::parse(now('Pacific/Tarawa')->toDateString())->diffInDays(\Carbon\Carbon::parse($deadline->toDateString()), false);
    }

    public function verdictLabel(): ?string
    {
        return $this->verdict ? (self::VERDICTS[$this->verdict] ?? ucfirst(str_replace('_', ' ', $this->verdict))) : null;
    }

    public function outcomeLabel(): ?string
    {
        return $this->court_outcome ? (self::OUTCOMES[$this->court_outcome] ?? ucfirst($this->court_outcome)) : null;
    }

    /**
     * The lawyer on the case records and corrects the court case; the DPP
     * and the administrator can too.
     */
    public function canBeEditedBy(User $user): bool
    {
        if ($user->hasAnyRole(['dpp', 'super_admin'])) {
            return true;
        }

        $lawyerId = $this->case?->lawyer_id;

        return $user->can('RecordCourtCase:Case') && ($lawyerId === null || (int) $lawyerId === (int) $user->id);
    }

    public function canBeDeletedBy(User $user): bool
    {
        return $user->can('Delete:Case');
    }
}
