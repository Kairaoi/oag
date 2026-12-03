<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A case document: PDF, Word or image.
 *
 * Laravel's "mimes" rule only trusts the type read from the file's content.
 * Some genuine .docx/.doc files (made by tools other than Word, or older
 * Word versions) are read as a generic binary/zip type and get rejected.
 * This rule accepts the content type when it is recognised, and otherwise
 * falls back to the file name's extension when the content is one of those
 * generic container types.
 */
class CaseDocument implements ValidationRule
{
    public const EXTENSIONS = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];

    /** Content types that Office files are sometimes reported as. */
    private const GENERIC_TYPES = [
        'application/octet-stream',
        'application/zip',
        'application/x-zip-compressed',
        'application/cdfv2',
        'application/x-ole-storage',
        'application/vnd.ms-office',
        'application/encrypted',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = $value instanceof UploadedFile ? $value->getClientOriginalName() : 'The file';

        if (!$value instanceof UploadedFile || !$value->isValid()) {
            $fail("{$name} could not be uploaded. Try again, or check it is under 20 MB.");
            return;
        }

        $clientExt = strtolower($value->getClientOriginalExtension());
        if (!in_array($clientExt, self::EXTENSIONS, true)) {
            $fail("{$name} is not a PDF, Word document or image (pdf, doc, docx, jpg, png).");
            return;
        }

        $guessed = $value->guessExtension();
        if (in_array($guessed, self::EXTENSIONS, true)) {
            return;
        }

        $mime = strtolower((string) $value->getMimeType());
        if (in_array($clientExt, ['doc', 'docx'], true) && in_array($mime, self::GENERIC_TYPES, true)) {
            return;
        }

        $fail("{$name} does not look like a real ".strtoupper($clientExt)." file. Open it and save it again as PDF or Word, then attach it.");
    }
}
