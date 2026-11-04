<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Resolve a publication whose provider outcome was never confirmed. */
class ReconcilePublicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'resolution' => ['required', 'string', Rule::in(['PUBLISHED', 'FAILED'])],
            'external_post_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            // The permalink ends up in an anchor, so anything but https is refused.
            'publication_url' => ['sometimes', 'nullable', 'string', 'starts_with:https://', 'url', 'max:2048'],
        ];
    }
}
