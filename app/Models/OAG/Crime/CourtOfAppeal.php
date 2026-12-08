<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use App\Models\OAG\Crime\CriminalCase; // Assumes case model is in this namespace

class CourtOfAppeal extends Model
{
    use Concerns\HasTrialRound, HasFactory, SoftDeletes;

    protected $table = 'court_of_appeals';
    protected $primaryKey = 'id';

    protected $fillable = [
        'case_id',
        'appeal_case_number',
        'appeal_filing_date',
        'filing_date_source',
        'judgment_delivered_date',
        'court_outcome',
        'decision_principle_established',
        'created_by',
        'updated_by',
    ];

    /**
     * case_name isn't a column on this table — it only ever arrives as a
     * joined 'cases.case_name' select alias — so this accessor fires
     * whenever it's read (DataTables listing, show page, etc.) and reverses
     * the caption when the defendant, not the court, filed the appeal.
     */
    public function getCaseNameAttribute($value)
    {
        return \App\Support\CaseCaption::forAppeal($value, $this->filing_date_source);
    }

    /**
     * Relationship to the main case.
     */
    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    /**
     * User who created the record.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * User who last updated the record.
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Who took the matter to the Court of Appeal (filing_date_source). */
    public const PARTIES = [
        'court' => 'The Republic (OAG appealing)',
        'defendant' => 'The accused (OAG responding)',
    ];

    public const OUTCOMES = ['win' => 'Won', 'lose' => 'Lost', 'retrial' => 'New trial ordered'];

    public function partyLabel(): ?string
    {
        return $this->filing_date_source ? (self::PARTIES[$this->filing_date_source] ?? ucfirst($this->filing_date_source)) : null;
    }

    public function outcomeLabel(): ?string
    {
        return $this->court_outcome ? (self::OUTCOMES[$this->court_outcome] ?? ucfirst($this->court_outcome)) : null;
    }

    /** The lawyer on the case records and corrects it (the DPP/administrator too). */
    public function canBeEditedBy(\App\Models\User $user): bool
    {
        if ($user->hasAnyRole(['dpp', 'super_admin'])) {
            return true;
        }
        $lawyerId = $this->case?->lawyer_id;

        return $user->can('RecordCourtOfAppeal:Case') && ($lawyerId === null || (int) $lawyerId === (int) $user->id);
    }

    public function canBeDeletedBy(\App\Models\User $user): bool
    {
        return $user->can('Delete:Case');
    }
}
