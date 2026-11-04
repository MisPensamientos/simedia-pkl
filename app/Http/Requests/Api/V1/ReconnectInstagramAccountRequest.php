<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Start a fresh link session for an account that lost its connection.
 *
 * Like the connect request, it carries no fields: the callback is built on the server.
 */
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
            'callback_url' => ['prohibited'],
        ];
    }
}
