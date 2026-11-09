<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Move a pending publication to another moment.
 *
 * The time is checked against the clock by `PublicationService`, the same rule the create and
 * cancel paths use, so a schedule can never be moved into the past.
 */
class ReschedulePublicationRequest extends FormRequest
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
