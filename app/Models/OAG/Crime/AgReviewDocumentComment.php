<?php

namespace App\Models\OAG\Crime;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A reviewer's comment on one attached document of a submission round. */
class AgReviewDocumentComment extends Model
{
    protected $fillable = ['ag_review_document_id', 'user_id', 'body'];

    public function document()
    {
        return $this->belongsTo(AgReviewDocument::class, 'ag_review_document_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Shape sent to the preview panel. */
    public function toPanelArray(?User $viewer = null): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->user?->name ?? 'Unknown',
            'role' => $this->user ? AgReviewDocument::roleLabel($this->user) : '',
            'at' => $this->created_at?->timezone('Pacific/Tarawa')->format('d M Y, H:i'),
            'mine' => $viewer && $viewer->id === $this->user_id,
        ];
    }
}
