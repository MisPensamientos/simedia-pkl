<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreManualSentimentPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'caption' => ['required', 'string', 'max:8000'],
            'url' => ['nullable', 'string', 'url:http,https', 'max:2000'],
            'source' => ['nullable', 'string', 'max:120'],
            'image_url' => ['nullable', 'string', 'url:http,https', 'max:2000'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
