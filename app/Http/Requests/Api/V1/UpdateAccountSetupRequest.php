<?php

namespace App\Http\Requests\Api\V1;

use App\Services\Templates\TemplateRegistry;
use App\Support\Provinces;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The two answers the account setup wizard collects after a connection succeeds.
 *
 * Both are required because the wizard saves them together: an account with a province but no
 * template would look finished while still falling back to a default design.
 */
class UpdateAccountSetupRequest extends FormRequest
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
            // The catalogue is the only source of valid names, so a typo or a stale client is
            // refused rather than stored as an unusable location.
            'location' => ['required', 'string', Rule::in(Provinces::names())],
            'template_id' => ['required', 'string', Rule::in(app(TemplateRegistry::class)->allIdsForUser((int) $this->user()?->id))],
        ];
    }
}
