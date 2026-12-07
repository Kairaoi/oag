<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class AgReview extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ag_reviews';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'case_id',
        'submitted_by',
        'submitted_at',
        'submission_notes',
        'status',
        'recommendation',
        'dpp_id',
        'dpp_comments',
        'dpp_decided_at',
        'forwarded_to_ag_at',
        'ag_decision',
        'decision_date',
        'ag_comments',
        'charge_signed_at',
        'ag_signature_path',
        'ag_signed_by',
        'ag_signed_at',
        'brief_file_path',
        'brief_file_name',
        'charge_file_path',
        'charge_file_name',
        'signed_charge_file_path',
        'signed_charge_file_name',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'submitted_at' => 'date',
        'decision_date' => 'date',
        'dpp_decided_at' => 'datetime',
        'forwarded_to_ag_at' => 'date',
        'charge_signed_at' => 'date',
        'ag_signed_at' => 'datetime',
    ];

    /*
     * Criminal Prosecution Division procedure (steps 5-12): the assigned
     * lawyer submits the file with a brief and charge to the DPP; the DPP
     * returns it for revision or forwards it to the AG; the AG approves it
     * or returns it to the DPP, who sends it back to the lawyer. A returned
     * submission is finished - the lawyer resubmits as a new row, so each
     * row is one round of the back-and-forth.
     */
    public const STATUS_PENDING_DPP = 'pending_dpp';
    public const STATUS_PENDING_AG = 'pending_ag';
    public const STATUS_RETURNED_BY_AG = 'returned_by_ag';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_APPROVED = 'approved';
    /** Approved for further investigation, and the Police have sent the file back: the lawyer starts a new round. */
    public const STATUS_INVESTIGATED = 'investigated';

    public const STATUSES = [
        self::STATUS_PENDING_DPP => 'With DPP',
        self::STATUS_PENDING_AG => 'Submitted to AG',
        self::STATUS_RETURNED_BY_AG => 'Returned by AG',
        self::STATUS_RETURNED => 'Returned for revision',
        self::STATUS_APPROVED => 'Approved by AG',
        self::STATUS_INVESTIGATED => 'Back from Police',
    ];

    /** A submission still in play, so the case can't be submitted again. */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING_DPP, self::STATUS_PENDING_AG, self::STATUS_RETURNED_BY_AG, self::STATUS_APPROVED,
    ];

    /**
     * Rows written before the DPP step (or straight into the table) may have
     * no status; read it from ag_decision instead. Use this anywhere status
     * is queried in SQL.
     */
    public const EFFECTIVE_STATUS_SQL = "COALESCE(ag_reviews.status, CASE ag_reviews.ag_decision WHEN 'approved' THEN 'approved' WHEN 'rejected' THEN 'returned' ELSE 'pending_ag' END)";

    /** The lawyer's recommendation decides what an AG approval leads to. */
    public const RECOMMENDATIONS = [
        'prosecute' => 'Prosecute - OAG files the charge in court',
        'magistrates_police' => "Triable in the Magistrate's Court - return to Police to prosecute",
        'further_investigation' => 'Return to Police for further investigation',
        'closure' => 'Insufficient evidence - close the file and return it to Police',
    ];

    /**
     * Which recommendations fit the lawyer's evidence finding. A finding with
     * only one gets it filled in (DppSubmission::recommendationFor()).
     */
    public const RECOMMENDATIONS_BY_EVIDENCE = [
        'sufficient_evidence' => ['prosecute', 'magistrates_police'],
        'insufficient_evidence' => ['closure'],
        'returned_to_police' => ['further_investigation'],
    ];

    public const DOCUMENTS = [
        'charge' => 'Draft charge(s)',
        'brief' => 'Legal brief / supporting documents',
        'signed_charge' => 'Signed charge',
    ];

    public function dpp()
    {
        return $this->belongsTo(User::class, 'dpp_id');
    }

    public function stage(): string
    {
        if ($this->status) {
            return $this->status;
        }

        return match ($this->ag_decision) {
            'approved' => self::STATUS_APPROVED,
            'rejected' => self::STATUS_RETURNED,
            default => self::STATUS_PENDING_AG,
        };
    }

    public function stageLabel(): string
    {
        return self::STATUSES[$this->stage()] ?? ucfirst($this->stage());
    }

    public function recommendationKey(): string
    {
        return $this->recommendation ?: 'prosecute';
    }

    public function recommendationLabel(): string
    {
        return self::RECOMMENDATIONS[$this->recommendationKey()] ?? $this->recommendationKey();
    }

    /** Approval leads to filing a charge in court (Registry dispatch). */
    public function isProsecution(): bool
    {
        return $this->recommendationKey() === 'prosecute';
    }

    /** Waiting on the AG's decision. */
    public function isPending(): bool
    {
        return $this->stage() === self::STATUS_PENDING_AG;
    }

    /**
     * Only the AG records the decision, and only once: after approval the
     * file moves on to the Registry, and after a return the lawyer resubmits
     * as a new round, so a decided submission is a record, not a draft.
     */
    public function canRecordDecision(User $user): bool
    {
        return $this->isPending() && $user->can('DecideAgReview:Case');
    }

    /** The DPP (Review:Case) reviews new submissions and AG returns. */
    public function awaitsDpp(): bool
    {
        return in_array($this->stage(), [self::STATUS_PENDING_DPP, self::STATUS_RETURNED_BY_AG], true);
    }

    public function canDppAct(User $user): bool
    {
        return $this->awaitsDpp() && $user->can('Review:Case');
    }

    /**
     * The DPP may withdraw a submission sent in error while nobody has
     * decided on it yet. Decided rounds are never deleted (an approval is
     * what lets the Registry act on the file).
     */
    public function canBeDeletedBy(User $user): bool
    {
        return in_array($this->stage(), [self::STATUS_PENDING_DPP, self::STATUS_PENDING_AG], true)
            && $user->can('Review:Case');
    }

    public function documents()
    {
        return $this->hasMany(AgReviewDocument::class)->orderBy('id');
    }

    public function documentsOf(string $type)
    {
        return $this->documents->where('type', $type)->values();
    }

    public function hasDocument(string $type): bool
    {
        return $this->documents()->where('type', $type)->exists();
    }


    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function signedBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'ag_signed_by');
    }

    public function isSigned(): bool
    {
        return (bool) $this->ag_signature_path;
    }

    /**
     * The AG's signature as an inline image, so it prints on the charge in
     * every view (including the public certificate link) without a separate
     * authorised request.
     */
    public function signatureDataUri(): ?string
    {
        if (!$this->ag_signature_path || !\Illuminate\Support\Facades\Storage::disk('local')->exists($this->ag_signature_path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($this->ag_signature_path));
    }
}
