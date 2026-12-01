<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A file attached to one submission round (see AgReview::DOCUMENTS). */
class AgReviewDocument extends Model
{
    protected $fillable = ['ag_review_id', 'type', 'path', 'original_name', 'size', 'uploaded_by'];

    public function agReview()
    {
        return $this->belongsTo(AgReview::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
