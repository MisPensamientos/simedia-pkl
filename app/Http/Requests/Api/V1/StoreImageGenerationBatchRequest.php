<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ImageSource;
use App\Enums\ImageStyle;
use App\Models\Content;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'image_source' => ['sometimes', 'string', Rule::enum(ImageSource::class)],
            'style' => ['sometimes', 'string', Rule::enum(ImageStyle::class)],
            // A per-slide override: `{"2": "anime"}` draws slide 2 as anime and leaves the rest on
            // the batch style. Absent keys keep the older single-style behaviour.
            'styles' => ['sometimes', 'array'],
            'styles.*' => ['string', Rule::enum(ImageStyle::class)],
            // Drawing a slide that already has a picture overwrites it; that costs a generation, so
            // it must be asked for.
            'replace' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * A style key that names a slide the batch does not draw is a mistake, not something to ignore.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $indexes = array_map('intval', (array) $this->input('slide_indexes', []));
                $styles = (array) $this->input('styles', []);

                foreach (array_keys($styles) as $key) {
                    if (! in_array((int) $key, $indexes, true)) {
                        $validator->errors()->add('styles', 'A style was sent for a slide that is not being drawn.');

                        return;
                    }
                }
            },
        ];
    }
}
