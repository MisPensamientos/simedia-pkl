<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Start a Connect Link session.
 *
 * The callback is optional and must be an absolute URL when it is given; the provider redirects the
 * browser there after the operator authorises the account.
 */
class StoreInstagramAccountRequest extends FormRequest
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
