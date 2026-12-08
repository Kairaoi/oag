<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Procedure step 15(3): an appeal lodged by the accused. The law clerk
 * (Registrar) brings it to the AG, who allocates it to a lawyer directly or
 * sends it to the DPP for allocation. The allocated lawyer then handles the
 * appeal (records it as the respondent).
 */
class AppealNotice extends Model
{
    use Concerns\HasTrialRound, SoftDeletes;

    public const STATUS_WITH_AG = 'with_ag';
    public const STATUS_WITH_DPP = 'with_dpp';
    public const STATUS_ALLOCATED = 'allocated';

    public const STATUSES = [
        self::STATUS_WITH_AG => 'With the AG',
        self::STATUS_WITH_DPP => 'With the DPP for allocation',
        self::STATUS_ALLOCATED => 'Allocated',
    ];

    protected $fillable = [
        'case_id', 'court_case_id', 'received_date', 'notes', 'status', 'registered_by',
        'ag_id', 'ag_actioned_at', 'ag_comments',
        'allocated_lawyer_id', 'allocated_by', 'allocated_at',
    ];

    protected $casts = [
        'received_date' => 'date',
        'ag_actioned_at' => 'datetime',
        'allocated_at' => 'datetime',
    ];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'court_case_id');
    }

    /** Appeals by the accused that lawyers recorded on the same case. */
    public function defenceAppeals()
    {
        return $this->hasMany(AppealDetail::class, 'case_id', 'case_id')->where('filing_date_source', 'defendant')->oldest('id');
    }

    /** The same, when the judgment was the High Court's. */
    public function defenceCourtOfAppeals()
    {
        return $this->hasMany(CourtOfAppeal::class, 'case_id', 'case_id')->where('filing_date_source', 'defendant')->oldest('id');
    }

    /** The appeal the lawyer recorded for this notice, not one from before it. */
    public function recordedAppeal(): AppealDetail|CourtOfAppeal|null
    {
        return $this->defenceAppeals->concat($this->defenceCourtOfAppeals)->first(fn ($appeal) => $appeal->created_at >= $this->created_at);
    }

    public function registeredBy()
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function ag()
    {
        return $this->belongsTo(User::class, 'ag_id');
    }

    public function allocatedLawyer()
    {
        return $this->belongsTo(User::class, 'allocated_lawyer_id');
    }

    public function allocatedBy()
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function statusLabel(): string
    {
        return $this->trashed() ? 'Cancelled: recorded by mistake' : (self::STATUSES[$this->status] ?? $this->status);
    }

    /** The AG allocates directly or sends to the DPP; the DPP allocates. */
    public function canAllocate(User $user): bool
    {
        return ! $this->trashed()
            && (($this->status === self::STATUS_WITH_AG && $user->can('DecideAppealGrounds:Case'))
                || ($this->status === self::STATUS_WITH_DPP && $user->can('Allocate:Case')));
    }

    /** The Registry may undo a wrong entry until a lawyer has been given the appeal. */
    public function canCancel(User $user): bool
    {
        return ! $this->trashed()
            && in_array($this->status, [self::STATUS_WITH_AG, self::STATUS_WITH_DPP], true)
            && $user->can('RecordCourtNotice:Case');
    }

    public function canSendToDpp(User $user): bool
    {
        return ! $this->trashed() && $this->status === self::STATUS_WITH_AG && $user->can('DecideAppealGrounds:Case');
    }
}
