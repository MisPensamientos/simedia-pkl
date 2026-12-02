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
            'config.designMode' => ['sometimes', 'string', Rule::in(['shared', 'per-role'])],
            'config.roles' => ['sometimes', 'nullable', 'array'],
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
            'config.slotStyles.*.fontSize' => ['sometimes', 'nullable', 'numeric', 'between:1,500'],
            'config.slotStyles.*.width' => ['sometimes', 'nullable', 'numeric', 'between:5,100'],
            'config.slotStyles.*.height' => ['sometimes', 'nullable', 'numeric', 'between:3,180'],
            'config.slotStyles.*.scale' => ['sometimes', 'nullable', 'numeric', 'between:0.25,4'],
            'config.slotOffsets' => ['sometimes', 'nullable', 'array'],
            'config.slotOffsets.*' => ['sometimes', 'array'],
            'config.slotOffsets.*.x' => ['required', 'numeric', 'between:-150,150'],
            'config.slotOffsets.*.y' => ['required', 'numeric', 'between:-200,200'],
            ...$this->layerRules('config.layers'),
            'config.roles.cover' => ['sometimes', 'nullable', 'array'],
            'config.roles.cover.html' => ['sometimes', 'nullable', 'string', 'max:24000'],
            'config.roles.cover.css' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'config.roles.cover.slots' => ['sometimes', 'array'],
            'config.roles.cover.slots.*' => ['sometimes', 'boolean'],
            'config.roles.cover.slotStyles' => ['sometimes', 'nullable', 'array'],
            'config.roles.cover.slotStyles.*' => ['sometimes', 'array'],
            'config.roles.cover.slotStyles.*.color' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.cover.slotStyles.*.background' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.cover.slotStyles.*.fontSize' => ['sometimes', 'nullable', 'numeric', 'between:1,500'],
            'config.roles.cover.slotStyles.*.width' => ['sometimes', 'nullable', 'numeric', 'between:5,100'],
            'config.roles.cover.slotStyles.*.height' => ['sometimes', 'nullable', 'numeric', 'between:3,180'],
            'config.roles.cover.slotStyles.*.scale' => ['sometimes', 'nullable', 'numeric', 'between:0.25,4'],
            'config.roles.cover.slotOffsets' => ['sometimes', 'nullable', 'array'],
            'config.roles.cover.slotOffsets.*' => ['sometimes', 'array'],
            'config.roles.cover.slotOffsets.*.x' => ['required', 'numeric', 'between:-150,150'],
            'config.roles.cover.slotOffsets.*.y' => ['required', 'numeric', 'between:-200,200'],
            ...$this->layerRules('config.roles.cover.layers'),
            'config.roles.content' => ['sometimes', 'nullable', 'array'],
            'config.roles.content.html' => ['sometimes', 'nullable', 'string', 'max:24000'],
            'config.roles.content.css' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'config.roles.content.slots' => ['sometimes', 'array'],
            'config.roles.content.slots.*' => ['sometimes', 'boolean'],
            'config.roles.content.slotStyles' => ['sometimes', 'nullable', 'array'],
            'config.roles.content.slotStyles.*' => ['sometimes', 'array'],
            'config.roles.content.slotStyles.*.color' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.content.slotStyles.*.background' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.content.slotStyles.*.fontSize' => ['sometimes', 'nullable', 'numeric', 'between:1,500'],
            'config.roles.content.slotStyles.*.width' => ['sometimes', 'nullable', 'numeric', 'between:5,100'],
            'config.roles.content.slotStyles.*.height' => ['sometimes', 'nullable', 'numeric', 'between:3,180'],
            'config.roles.content.slotStyles.*.scale' => ['sometimes', 'nullable', 'numeric', 'between:0.25,4'],
            'config.roles.content.slotOffsets' => ['sometimes', 'nullable', 'array'],
            'config.roles.content.slotOffsets.*' => ['sometimes', 'array'],
            'config.roles.content.slotOffsets.*.x' => ['required', 'numeric', 'between:-150,150'],
            'config.roles.content.slotOffsets.*.y' => ['required', 'numeric', 'between:-200,200'],
            ...$this->layerRules('config.roles.content.layers'),
            'config.roles.cta' => ['sometimes', 'nullable', 'array'],
            'config.roles.cta.html' => ['sometimes', 'nullable', 'string', 'max:24000'],
            'config.roles.cta.css' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'config.roles.cta.slots' => ['sometimes', 'array'],
            'config.roles.cta.slots.*' => ['sometimes', 'boolean'],
            'config.roles.cta.slotStyles' => ['sometimes', 'nullable', 'array'],
            'config.roles.cta.slotStyles.*' => ['sometimes', 'array'],
            'config.roles.cta.slotStyles.*.color' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.cta.slotStyles.*.background' => ['sometimes', 'nullable', 'string', 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/'],
            'config.roles.cta.slotStyles.*.fontSize' => ['sometimes', 'nullable', 'numeric', 'between:1,500'],
            'config.roles.cta.slotStyles.*.width' => ['sometimes', 'nullable', 'numeric', 'between:5,100'],
            'config.roles.cta.slotStyles.*.height' => ['sometimes', 'nullable', 'numeric', 'between:3,180'],
            'config.roles.cta.slotStyles.*.scale' => ['sometimes', 'nullable', 'numeric', 'between:0.25,4'],
            'config.roles.cta.slotOffsets' => ['sometimes', 'nullable', 'array'],
            'config.roles.cta.slotOffsets.*' => ['sometimes', 'array'],
            'config.roles.cta.slotOffsets.*.x' => ['required', 'numeric', 'between:-150,150'],
            'config.roles.cta.slotOffsets.*.y' => ['required', 'numeric', 'between:-200,200'],
            ...$this->layerRules('config.roles.cta.layers'),
            'config.slots' => ['sometimes', 'array'],
            'config.slots.category' => ['sometimes', 'boolean'],
            'config.slots.headline' => ['sometimes', 'boolean'],
            'config.slots.opening' => ['sometimes', 'boolean'],
            'config.slots.handle' => ['sometimes', 'boolean'],
            'config.slots.source' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function layerRules(string $prefix): array
    {
        $colorRegex = 'regex:/^(?:#[0-9a-fA-F]{3}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|transparent)$/';

        return [
            $prefix => ['sometimes', 'nullable', 'array', 'max:40'],
            "{$prefix}.*" => ['required', 'array'],
            "{$prefix}.*.id" => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{1,40}$/'],
            "{$prefix}.*.type" => ['required', 'string', Rule::in(['slot', 'logo', 'text', 'shape', 'scrim'])],
            "{$prefix}.*.name" => ['required', 'string', 'max:60'],
            "{$prefix}.*.visible" => ['required', 'boolean'],
            "{$prefix}.*.locked" => ['required', 'boolean'],
            "{$prefix}.*.x" => ['required', 'numeric', 'between:-50,150'],
            "{$prefix}.*.y" => ['required', 'numeric', 'between:-50,220'],
            "{$prefix}.*.width" => ['required', 'numeric', 'between:0.3,120'],
            "{$prefix}.*.height" => ['nullable', 'numeric', 'between:0.3,220'],
            "{$prefix}.*.rotation" => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            "{$prefix}.*.opacity" => ['sometimes', 'nullable', 'numeric', 'between:0,100'],
            "{$prefix}.*.slotKey" => ['sometimes', 'nullable', 'string', Rule::in(['category', 'headline', 'opening', 'handle', 'source'])],
            "{$prefix}.*.hideIfEmpty" => ['sometimes', 'boolean'],
            "{$prefix}.*.text" => ['sometimes', 'nullable', 'string', 'max:500'],
            "{$prefix}.*.fontSize" => ['sometimes', 'nullable', 'numeric', 'between:1,500'],
            "{$prefix}.*.fontWeight" => ['sometimes', 'nullable', 'integer', Rule::in([400, 500, 600, 700, 800])],
            "{$prefix}.*.textAlign" => ['sometimes', 'nullable', 'string', Rule::in(['left', 'center', 'right', 'justify'])],
            "{$prefix}.*.lineHeight" => ['sometimes', 'nullable', 'numeric', 'between:0.8,2.4'],
            "{$prefix}.*.letterSpacing" => ['sometimes', 'nullable', 'numeric', 'between:-0.1,0.4'],
            "{$prefix}.*.uppercase" => ['sometimes', 'boolean'],
            "{$prefix}.*.color" => ['sometimes', 'nullable', 'string', $colorRegex],
            "{$prefix}.*.shapeKind" => ['sometimes', 'nullable', 'string', Rule::in(['rectangle', 'circle', 'line', 'stripes', 'wave'])],
            "{$prefix}.*.background" => ['sometimes', 'nullable', 'string', $colorRegex],
            "{$prefix}.*.borderColor" => ['sometimes', 'nullable', 'string', $colorRegex],
            "{$prefix}.*.borderWidth" => ['sometimes', 'nullable', 'numeric', 'between:0,24'],
            "{$prefix}.*.borderRadius" => ['sometimes', 'nullable', 'numeric', 'between:0,999'],
            "{$prefix}.*.paddingX" => ['sometimes', 'nullable', 'numeric', 'between:0,20'],
            "{$prefix}.*.paddingY" => ['sometimes', 'nullable', 'numeric', 'between:0,20'],
            "{$prefix}.*.src" => ["required_if:{$prefix}.*.type,logo", 'nullable', 'string', 'starts_with:/storage/media/templates/', 'max:2048'],
            "{$prefix}.*.objectFit" => ['sometimes', 'nullable', 'string', Rule::in(['contain', 'cover'])],
            "{$prefix}.*.lockAspectRatio" => ['sometimes', 'boolean'],
            "{$prefix}.*.naturalWidth" => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            "{$prefix}.*.naturalHeight" => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            "{$prefix}.*.scrimDirection" => ['sometimes', 'nullable', 'string', Rule::in(['bottom', 'top', 'full'])],
            "{$prefix}.*.scrimColor" => ['sometimes', 'nullable', 'string', $colorRegex],
            "{$prefix}.*.scrimCoverage" => ['sometimes', 'nullable', 'numeric', 'between:20,100'],
        ];
    }
}
