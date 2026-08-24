<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class AppealGroundsReview extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'appeal_grounds_reviews';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'court_case_id',
        'case_id',
        'ag_decision',
        'ag_comments',
        'decision_date',
        'submitted_by',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'decision_date' => 'date',
    ];

    public function courtCase()
    {
        return $this->belongsTo(CourtCase::class, 'court_case_id');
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
}
