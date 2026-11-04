<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Finish a Connect Link session with the reference the provider issued.
 */
class CompleteInstagramAccountRequest extends FormRequest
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
            'connected_account_id' => ['required', 'string', 'max:255'],
        ];
    }
}
