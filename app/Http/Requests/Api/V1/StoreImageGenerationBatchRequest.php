<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ImageStyle;
use App\Models\Content;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ask for images on one carousel's selected text version.
 *
 * The prompt is never accepted from the client: the server builds it from the version's copy and
 * the style chosen in the source step, so a caller cannot smuggle instructions into it.
 */
class StoreImageGenerationBatchRequest extends FormRequest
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
            'slide_indexes' => ['required', 'array', 'min:1', 'max:5'],
            'slide_indexes.*' => ['required', 'integer', 'min:0', 'max:4', 'distinct'],
            'style' => ['sometimes', 'string', Rule::enum(ImageStyle::class)],
        ];
    }
}
