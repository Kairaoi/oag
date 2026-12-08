<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Model;

class AppealAssessmentGround extends Model
{
    protected $table = 'appeal_assessment_grounds';

    public const FINDINGS = [
        'upheld' => 'Upheld',
        'partly_upheld' => 'Partly upheld',
        'rejected' => 'Rejected',
        'not_determined' => 'Not determined',
    ];

    /** The same in plain words, for the form. */
    public const FINDING_MEANINGS = [
        'upheld' => 'the court agreed',
        'partly_upheld' => 'the court agreed with some of it',
        'rejected' => 'the court did not agree',
        'not_determined' => 'the court gave no answer',
    ];

    protected $fillable = [
        'appeal_assessment_id',
        'sort_order',
        'ground',
        'court_finding',
        'court_principles',
    ];

    public function assessment()
    {
        return $this->belongsTo(AppealAssessment::class, 'appeal_assessment_id');
    }

    public function getCourtFindingLabelAttribute(): ?string
    {
        return self::FINDINGS[$this->court_finding] ?? null;
    }
}
