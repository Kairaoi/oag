<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class CriminalCase extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'cases'; // Assuming your table is named 'cases'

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
    // app/Models/CriminalCase.php

    protected $fillable = [
        'case_file_number', 'date_file_received', 'case_name', 'date_of_incident',
        'lawyer_id', 'island_id', 'created_by', 'updated_by', 'status', 'reviewer_id', 'reviewed_at', 'rejection_reason',
        'is_appeal_case', 'is_on_appeal', 'accepted_at', 'rejected_at', 'accepted_by', 'rejected_by',
        'date_of_allocation', 'allocated_by',
        'closed_at', 'closed_by', 'closure_notes',
    ];
    

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
   
    /**
     * The attributes that should be mutated to dates.
     *
     * @var array
     */
    protected $dates = ['deleted_at'];

    protected $casts = [
        'closed_at' => 'date',
    ];

    /**
     * Validation rules for the model.
     *
     * @var array
     */
    public static $rules = [
        'case_file_number'      => 'required|string|max:255|unique:cases,case_file_number',
        'date_file_received'    => 'required|date',
        'case_name'             => 'required|string|max:255',
        'date_of_incident'    => 'nullable|date',
        'date_file_closed'      => 'nullable|date',
        'reason_for_closure_id' => 'nullable|exists:reasons_for_closure,id',
        'lawyer_id'             => 'required|exists:users,id',
        'island_id'             => 'required|exists:islands,id',
    ];

    /**
     * Relationships
     */

    // Relation with the User model (Lawyer)
    public function lawyer()
    {
        return $this->belongsTo(User::class, 'lawyer_id');
    }

    // Relation with the Island model
    public function island()
    {
        return $this->belongsTo(Island::class, 'island_id');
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

    // Relation with the closure reason
    public function closureReason()
    {
        return $this->belongsTo(ReasonsForClosure::class, 'reason_for_closure_id');
    }

    // User who accepted the case (may differ from the assigned lawyer when the DPP acts on it)
    public function acceptedBy()
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    // User who rejected the case (may differ from the assigned lawyer when the DPP acts on it)
    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    // User (the DPP) who allocated the case to its current lawyer
    public function allocatedBy()
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    // Relation with the Accused model
    public function accused()
    {
        return $this->hasMany(Accused::class, 'case_id');
    }

    // Relation with the Victim model
    public function victims()
    {
        return $this->hasMany(Victim::class, 'case_id');
    }

    public function courtHearings()
    {
        return $this->hasMany(CourtHearing::class, 'case_id')->orderBy('hearing_date');
    }

    // Relation with the Incident model
    public function incidents()
    {
        return $this->hasMany(Incident::class, 'case_id');
    }

    public function offences()
{
    return $this->belongsToMany(Offence::class, 'case_offence', 'case_id', 'offence_id')
                ->withPivot('category_id', 'is_domestic_violence', 'statute_reference', 'particulars')
                ->withTimestamps();
}

    /**
     * Statuses in which the Registrar may still correct a case they
     * registered: before a lawyer has accepted it. From acceptance on, the
     * case belongs to the lawyer (and the HOD).
     */
    public const REGISTRAR_EDITABLE_STATUSES = ['pending', 'allocated', 'reallocated'];

    /** A new case is allocated instead, and a closed one needs no lawyer. */
    public const LAWYER_CHANGEABLE_STATUSES = ['allocated', 'reallocated', 'accepted', 'rejected'];

    public const CANNOT_CHANGE_LAWYER = 'The lawyer can be changed only on an open case that already has one.';

    public function canChangeLawyer(): bool
    {
        return in_array($this->status, self::LAWYER_CHANGEABLE_STATUSES, true);
    }

    /**
     * Who may edit a case's registration details: the Registrar
     * (Create:Case) until a lawyer accepts it, and the HOD (DPP) or system
     * admin at any stage. Lawyers, allocators, the AG and anyone else may
     * only view them; a lawyer who spots a mistake asks the DPP.
     */
    public function canBeEditedBy(User $user): bool
    {
        if ($user->hasAnyRole(['dpp', 'super_admin'])) {
            return true;
        }

        return $user->can('Create:Case')
            && in_array($this->status, self::REGISTRAR_EDITABLE_STATUSES, true);
    }

    /** Deleting a case (and with it its history) is for the HOD only. */
    public static function canBeDeletedBy(User $user): bool
    {
        return $user->can('Delete:Case');
    }

    /**
     * The date ages on this case are counted to: the incident, or when the
     * file was received if the incident date is not known. Fixed, so an
     * accused's or victim's age does not count up with later birthdays.
     */
    public function ageReferenceDate(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($this->date_of_incident ?? $this->date_file_received ?? $this->created_at ?? now())->startOfDay();
    }

    /** Whole years from a date of birth to this case's reference date. */
    public function ageAtCase(string $dateOfBirth): int
    {
        return max(0, (int) \Carbon\Carbon::parse($dateOfBirth)->diffInYears($this->ageReferenceDate(), false));
    }

    /** "the incident (12 Feb 2026)", or when the file was received. */
    private function ageReferenceLabel(): string
    {
        return ($this->date_of_incident ? 'the incident' : 'the file was received') . ' (' . $this->ageReferenceDate()->format('j M Y') . ')';
    }

    private function bornAfterCase($dateOfBirth): bool
    {
        return $dateOfBirth && \Carbon\Carbon::parse($dateOfBirth)->toDateString() > $this->ageReferenceDate()->toDateString();
    }

    /** Validation rule: nobody on this case can be born after it happened. */
    public function dateOfBirthRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (strtotime((string) $value) && $this->bornAfterCase($value)) {
                $fail('The :attribute is after ' . $this->ageReferenceLabel() . '. Check both dates.');
            }
        };
    }

    /** Dates on the case that cannot be right, or need a second look. */
    public function dateWarnings(): array
    {
        $warnings = [];
        foreach ([...$this->accused, ...$this->victims] as $person) {
            $name = trim($person->first_name . ' ' . $person->last_name);
            if ($this->bornAfterCase($person->date_of_birth)) {
                $warnings[] = "$name was born after {$this->ageReferenceLabel()}.";
            } elseif ($person instanceof Accused && $person->date_of_birth && ($age = $this->ageAtCase($person->date_of_birth)) < 10) {
                $warnings[] = "$name, the accused, was only $age years old when " . ($this->date_of_incident ? 'it happened' : 'the file was received') . ' (' . $this->ageReferenceDate()->format('j M Y') . ').';
            }
        }

        return $warnings;
    }

    /** The court's latest verdict went against the OAG and no appeal is recorded. */
    public function lostWithoutAppeal(): bool
    {
        $trial = CourtCase::currentRound()->where('case_id', $this->id)->latest('id')->first();

        return $trial && in_array($trial->verdict, ['not_guilty', 'dismissed'], true)
            && ! AppealDetail::currentRound()->where('case_id', $this->id)->exists() && ! CourtOfAppeal::currentRound()->where('case_id', $this->id)->exists();
    }

    /** The AG's recorded decision not to appeal the current judgment, if any. */
    public function noAppealDecision(): ?AppealAssessment
    {
        $judgment = CourtCase::currentRound()->where('case_id', $this->id)->latest('id')->first();

        return $judgment ? AppealAssessment::with('ag')->where('court_case_id', $judgment->id)->where('ag_decision', 'no_appeal')->first() : null;
    }

    /** No more court dates on a closed case, or a lost one that nobody has appealed. */
    public function mayHaveHearings(): bool
    {
        return $this->status !== 'closed'
            && (! $this->lostWithoutAppeal() || CourtCase::currentRound()->where('case_id', $this->id)->latest('id')->value('is_appealed'));
    }
}
