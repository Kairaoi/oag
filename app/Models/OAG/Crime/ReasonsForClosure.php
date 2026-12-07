<?php

namespace App\Models\OAG\Crime;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class ReasonsForClosure extends Model
{
    use SoftDeletes;

    /** Reasons that end a case, so they cannot send it back to be investigated. */
    private const CLOSE_ONLY = ['case resolved out of court', 'legal technicality'];

    public static function isCloseOnly(?string $description): bool
    {
        return in_array(mb_strtolower(trim((string) $description)), self::CLOSE_ONLY, true);
    }

    /** Does this reason fit the lawyer's finding? */
    public static function fitsFinding($reasonId, ?string $evidenceStatus): bool
    {
        return $evidenceStatus !== 'returned_to_police'
            || ! self::isCloseOnly(self::whereKey($reasonId)->value('reason_description'));
    }

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'reasons_for_closure';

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
     * The data type of the auto-incrementing ID.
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
        'reason_description',
        'created_by',
        'updated_by',
    ];

    /**
     * Validation rules for the model.
     *
     * @var array
     */
    public static $rules = [
        'reason_description' => 'required|string',
        'created_by' => 'required|exists:users,id',
        'updated_by' => 'nullable|exists:users,id',
    ];

    /**
     * Get the user who created the reason for closure record.
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated the reason for closure record.
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
