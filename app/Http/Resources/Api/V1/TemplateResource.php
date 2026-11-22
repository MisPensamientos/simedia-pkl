<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Template;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Template */
class TemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $config = is_array($this->config) ? $this->config : [];
        $colors = is_array($config['colors'] ?? null) ? $config['colors'] : [];

        return [
            'id' => $this->slug,
            'name' => $this->name,
            'description' => $this->description ?? '',
            'contentType' => $this->content_type,
            'layout' => 'custom-overlay',
            'accent' => $colors['accent'] ?? 'oklch(0.61 0.134 161)',
            'tagBackground' => $colors['tag'] ?? 'oklch(0.35 0.09 161)',
            'footerBackground' => $colors['footer'] ?? 'oklch(0.27 0.06 161 / 55%)',
            'backdrop' => [
                'kind' => 'synthetic',
                'label' => 'Custom template',
                'gradient' => 'linear-gradient(165deg, oklch(0.3 0.05 220), oklch(0.12 0.02 220))',
            ],
            'customConfig' => $config,
        ];
    }
}
