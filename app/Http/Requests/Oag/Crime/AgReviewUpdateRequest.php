<?php

namespace App\Http\Requests\Oag\Crime;

use App\Models\OAG\Crime\AgReview;
use Illuminate\Foundation\Http\FormRequest;

class AgReviewUpdateRequest extends FormRequest
{
    private ?AgReview $agReview = null;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('DecideAgReview:Case'), 403);

        $this->agReview = AgReview::find($this->route('ag_review'));
        abort_if($this->agReview && !$this->agReview->isPending(), 403, 'This file is not waiting for the AG\'s decision.');

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $prosecution = $this->agReview?->isProsecution() ?? false;

        return [
            'ag_decision' => 'required|in:approved,rejected',
            'decision_date' => 'required|date',
            // A return goes to the DPP and then the lawyer, who need to know
            // what to work on (procedure step 9).
            'ag_comments' => 'required_if:ag_decision,rejected|nullable|string|max:5000',
            // Procedure step 10: the AG signs the charge when approving a
            // prosecution - drawn on the page, or the AG's saved signature.
            'ag_signature' => 'nullable|string|max:1500000',
            'use_saved_signature' => 'nullable|boolean',
            'remember_signature' => 'nullable|boolean',
            'signed_charge_file' => ['nullable', 'file', 'max:20480', new \App\Rules\CaseDocument],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (!$this->agReview?->isProsecution() || $this->input('ag_decision') !== 'approved') {
                return;
            }
            if ($this->boolean('use_saved_signature') && $this->savedSignaturePath()) {
                return;
            }
            if ($this->filled('ag_signature') && $this->signaturePng() === null) {
                $validator->errors()->add('ag_signature', 'The signature could not be read. Clear it and sign again.');
            } elseif (!$this->filled('ag_signature')) {
                $validator->errors()->add('ag_signature', 'Sign the charge before approving.');
            }
        });
    }

    /** The drawn signature as PNG bytes, or null if it is not a valid PNG image. */
    public function signaturePng(): ?string
    {
        $value = (string) $this->input('ag_signature');
        if (!str_starts_with($value, 'data:image/png;base64,')) {
            return null;
        }
        $png = base64_decode(substr($value, strlen('data:image/png;base64,')), true);
        if ($png === false || strlen($png) > 1024 * 1024) {
            return null;
        }
        $info = @getimagesizefromstring($png);

        return $info && $info[2] === IMAGETYPE_PNG ? $png : null;
    }

    /** The signed-in AG's saved signature file, if there is one. */
    public function savedSignaturePath(): ?string
    {
        $path = $this->user()->signature_path;

        return $path && \Illuminate\Support\Facades\Storage::disk('local')->exists($path) ? $path : null;
    }

    public function messages(): array
    {
        return [
            'ag_comments.required_if' => 'Add your comments for the DPP and the lawyer when returning the file.',
        ];
    }
}
