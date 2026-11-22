<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'content_type' => ['sometimes', 'string', Rule::in(['Single Image', 'Carousel'])],
            'config' => ['required', 'array'],
            'config.frames' => ['sometimes', 'array'],
            'config.frames.cover' => ['sometimes', 'nullable', 'string', 'starts_with:/storage/media/templates/', 'max:2048'],
            'config.frames.content' => ['sometimes', 'nullable', 'string', 'starts_with:/storage/media/templates/', 'max:2048'],
            'config.frames.cta' => ['sometimes', 'nullable', 'string', 'starts_with:/storage/media/templates/', 'max:2048'],
            'config.html' => ['sometimes', 'nullable', 'string', 'max:24000'],
            'config.css' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'config.colors' => ['sometimes', 'array'],
            'config.colors.accent' => ['sometimes', 'string', 'max:80'],
            'config.colors.tag' => ['sometimes', 'string', 'max:80'],
            'config.colors.ink' => ['sometimes', 'string', 'max:80'],
            'config.colors.footer' => ['sometimes', 'string', 'max:80'],
            'config.colors.scrim' => ['sometimes', 'string', 'max:180'],
            'config.colors.scrimOpacity' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'config.layout' => ['sometimes', 'array'],
            'config.layout.verticalAlign' => ['sometimes', 'string', Rule::in(['top', 'center', 'bottom'])],
            'config.layout.textAlign' => ['sometimes', 'string', Rule::in(['left', 'center'])],
            'config.layout.paddingX' => ['sometimes', 'integer', 'min:4', 'max:14'],
            'config.layout.paddingY' => ['sometimes', 'integer', 'min:6', 'max:24'],
            'config.slotStyles' => ['sometimes', 'nullable', 'array'],
            'config.slotStyles.*' => ['sometimes', 'array'],
            'config.slotStyles.*.color' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.slotStyles.*.background' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.slotStyles.*.fontSize' => ['sometimes', 'nullable', 'numeric', 'between:8,120'],
            'config.slotStyles.*.width' => ['sometimes', 'nullable', 'numeric', 'between:5,100'],
            'config.slotStyles.*.height' => ['sometimes', 'nullable', 'numeric', 'between:3,180'],
            'config.slotStyles.*.scale' => ['sometimes', 'nullable', 'numeric', 'between:0.25,4'],
            'config.slotOffsets' => ['sometimes', 'nullable', 'array'],
            'config.slotOffsets.*' => ['sometimes', 'array'],
            'config.slotOffsets.*.x' => ['required', 'numeric', 'between:-150,150'],
            'config.slotOffsets.*.y' => ['required', 'numeric', 'between:-200,200'],
            'config.slots' => ['sometimes', 'array'],
            'config.slots.category' => ['sometimes', 'boolean'],
            'config.slots.headline' => ['sometimes', 'boolean'],
            'config.slots.opening' => ['sometimes', 'boolean'],
            'config.slots.handle' => ['sometimes', 'boolean'],
            'config.slots.source' => ['sometimes', 'boolean'],
        ];
    }
}
