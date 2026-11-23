<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\ContentAspect;
use App\Enums\ImageStyle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSlideImageRequest extends FormRequest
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
            'prompt' => ['nullable', 'string', 'max:400'],
            'headline' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:1000'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'aspect' => ['sometimes', 'string', Rule::enum(ContentAspect::class)],
            'style' => ['sometimes', 'string', Rule::enum(ImageStyle::class)],
            'role' => ['sometimes', 'string', Rule::in(['single', 'cover', 'content', 'cta'])],
            'slide_index' => ['sometimes', 'integer', 'between:0,4'],
        ];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $fields = ['prompt', 'headline', 'body', 'caption'];

                foreach ($fields as $field) {
                    $value = $this->input($field);

                    if (is_string($value) && trim($value) !== '') {
                        return;
                    }
                }

                $validator->errors()->add('prompt', 'Add a visual prompt, headline, or slide text before drawing this slide.');
            },
        ];
    }
}
