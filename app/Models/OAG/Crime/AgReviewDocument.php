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

    public function comments()
    {
        return $this->hasMany(AgReviewDocumentComment::class)->oldest();
    }

    public function extension(): string
    {
        return strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }

    /** How the browser can show it: pdf, image, docx, or none (e.g. old .doc). */
    public function previewKind(): string
    {
        return match ($this->extension()) {
            'pdf' => 'pdf',
            'jpg', 'jpeg', 'png' => 'image',
            'docx' => 'docx',
            default => 'none',
        };
    }

    public function mimeType(): string
    {
        return match ($this->extension()) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            default => 'application/octet-stream',
        };
    }

    /** Short role label shown next to a commenter's name. */
    public static function roleLabel(User $user): string
    {
        return match (true) {
            $user->hasRole('ag') => 'AG',
            $user->hasRole('dpp') => 'DPP',
            $user->hasRole('registrar') => 'Registry',
            $user->hasRole('user') => 'Lawyer',
            $user->hasRole('super_admin') => 'Admin',
            default => '',
        };
    }
}
