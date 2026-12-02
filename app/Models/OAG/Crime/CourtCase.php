<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class CourtCase extends Model
{
    use HasFactory, SoftDeletes;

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
}
