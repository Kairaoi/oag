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
