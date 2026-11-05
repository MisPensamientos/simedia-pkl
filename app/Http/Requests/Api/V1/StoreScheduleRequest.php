<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Schedule a saved draft for a future time.
 *
 * The date is parsed and checked against the clock by `PublicationService`, which owns the rule
 * that the operator picks the time and the server never does.
 */
class StoreScheduleRequest extends FormRequest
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
            'scheduled_at' => ['required', 'string', 'date'],
        ];
    }
}
