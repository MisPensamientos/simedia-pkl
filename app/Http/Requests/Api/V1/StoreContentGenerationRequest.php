<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Content;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Start one AI text request against a saved content.
 *
 * The content must already exist so the result has a parent version to hang from. `version_id`
 * names the version the model reads, never the one it replaces: the operator chooses afterwards.
 */
class StoreContentGenerationRequest extends FormRequest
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
        /** @var Content|null $content */
        $content = $this->route('content');

        return [
            'version_id' => [
                'required',
                'integer',
                Rule::exists('content_versions', 'id')->where(
                    fn ($query) => $query->where('content_id', $content?->id ?? 0)
                ),
            ],
            'scope' => ['required', 'string', Rule::in(['all', 'slides', 'caption'])],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'stance' => ['sometimes', 'nullable', 'string', Rule::in(['contra', 'pro'])],
        ];
    }
}
