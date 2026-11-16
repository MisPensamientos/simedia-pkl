<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The keyword an operator wants to search.
 *
 * Two characters is the shortest keyword that can still be a word; sixty is what the column holds.
 */
class StoreSentimentSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'keyword' => ['required', 'string', 'min:2', 'max:60'],
        ];
    }
}
