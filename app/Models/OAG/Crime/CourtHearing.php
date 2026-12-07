<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use App\Models\OAG\Crime\CriminalCase;

class CourtHearing extends Model
{
    use SoftDeletes;

    protected $table = 'court_hearings';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'case_id',
        'hearing_date',
        'hearing_type',
        'hearing_notes',
        'is_completed',
        'has_verdict',
        'verdict',
        'verdict_details',
        'verdict_date',
        'sentencing_details',
        'reminded_lawyer_id',
        'created_by',
        'updated_by',
    ];

    // Plain Y-m-d in JSON too, so the list never shifts a date across timezones.
    protected $casts = [
        'hearing_date' => 'date:Y-m-d',
        'verdict_date' => 'date:Y-m-d',
        'is_completed' => 'boolean',
        'has_verdict' => 'boolean',
    ];

    protected static function booted(): void
    {
        // A new date needs a new reminder.
        static::updating(function (self $hearing) {
            if ($hearing->isDirty('hearing_date')) {
                $hearing->reminded_lawyer_id = null;
            }
        });
    }

    public const TYPE_PTC = 'PTC';

    /** Stored hearing_type => label shown to users. */
    public const TYPES = [
        'Mention' => 'Mention',
        'Plea' => 'Plea',
        'Bail' => 'Bail hearing',
        self::TYPE_PTC => 'Pre-Trial Conference (PTC)',
        'Trial' => 'Trial',
        'Judgment' => 'Judgment',
        'Sentencing' => 'Sentencing',
        'Other' => 'Other',
    ];

    /** Only the DPP and the case's assigned lawyer may add or change its hearings. */
    public static function canBeManagedBy(User $user, $lawyerId): bool
    {
        return $user->hasAnyRole(['dpp', 'super_admin'])
            || ($user->hasRole('user') && $lawyerId !== null && (int) $lawyerId === (int) $user->id);
    }

    public function typeLabel(): string
    {
        // Hearings typed in before the dropdown existed keep their own wording.
        return self::TYPES[$this->hearing_type] ?? (string) $this->hearing_type;
    }

    /** Hearings still to come: today or later, and not marked completed. */
    public function scopeUpcoming($query)
    {
        return $query->whereDate('court_hearings.hearing_date', '>=', today('Pacific/Tarawa'))
            ->where('court_hearings.is_completed', false);
    }

    /** Hearings whose day has passed on an active case, with nothing recorded about what happened. */
    public function scopeResultNeeded($query)
    {
        return $query->whereDate('court_hearings.hearing_date', '<', today('Pacific/Tarawa'))
            ->where('court_hearings.is_completed', false)
            ->whereHas('case', fn ($q) => $q->where('status', 'accepted'));
    }

    /** Where a hearing stands => label shown to users. */
    public const STATES = [
        'needed' => 'Result needed',
        'upcoming' => 'Upcoming',
        'completed' => 'Completed',
        'not_recorded' => 'Not recorded', // passed, on a case that is no longer active
    ];

    public function state(): string
    {
        if ($this->is_completed) {
            return 'completed';
        }
        if ($this->hearing_date->toDateString() >= now('Pacific/Tarawa')->toDateString()) {
            return 'upcoming';
        }

        return $this->case?->status === 'accepted' ? 'needed' : 'not_recorded';
    }

    /** Whether a verdict or sentence was recorded on the hearing itself. */
    public function holdsVerdict(): bool
    {
        return $this->has_verdict || $this->verdict || $this->verdict_date || $this->verdict_details || $this->sentencing_details;
    }

    /** What happened can be recorded from the day of the hearing, once. */
    public function canRecordResult(User $user): bool
    {
        return ! $this->is_completed
            && $this->hearing_date->toDateString() <= now('Pacific/Tarawa')->toDateString()
            && self::canBeManagedBy($user, $this->case?->lawyer_id);
    }

    public static $rules = [
        'case_id' => 'required|exists:cases,id',
        'hearing_date' => 'required|date',
        'hearing_type' => 'required|string',
        'hearing_notes' => 'nullable|string',
        'is_completed' => 'boolean',
        'has_verdict' => 'boolean',
        'verdict' => 'nullable|in:guilty,not_guilty,dismissed,withdrawn,other',
        'verdict_details' => 'nullable|string',
        'verdict_date' => 'nullable|date',
        'sentencing_details' => 'nullable|string',
        'created_by' => 'required|exists:users,id',
        'updated_by' => 'nullable|exists:users,id',
    ];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
