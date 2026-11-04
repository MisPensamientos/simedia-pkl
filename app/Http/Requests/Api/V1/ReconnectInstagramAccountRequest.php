<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** Start a fresh link session for an account that lost its connection. */
class ReconnectInstagramAccountRequest extends FormRequest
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
            'callback_url' => ['sometimes', 'nullable', 'url', 'starts_with:https://', 'max:2048'],
        ];
    }
}
