<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class CourtNotice extends Model
{
    use SoftDeletes;

    protected $table = 'court_notices';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'case_id',
        'notice_type',
        'notice_details',
        'hearing_date',
        'received_at',
        'received_by',
        'given_to_lawyer_at',
        'given_to_lawyer_by',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'hearing_date' => 'date:Y-m-d',
        'received_at' => 'datetime',
        'given_to_lawyer_at' => 'datetime',
    ];

    public function case()
    {
        return $this->belongsTo(CriminalCase::class, 'case_id');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function givenToLawyerBy()
    {
        return $this->belongsTo(User::class, 'given_to_lawyer_by');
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
