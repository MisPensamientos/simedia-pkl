<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Start a Connect Link session.
 *
 * The request carries no fields: the callback the provider redirects to is built on the server, so
 * a caller cannot choose where the browser is sent after authorising.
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
            // Rejected rather than ignored, so a caller that sends one learns it did not take effect.
            'callback_url' => ['prohibited'],
        ];
    }
}
