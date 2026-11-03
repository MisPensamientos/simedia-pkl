<?php

namespace App\Enums;

/**
 * The image provider. One case on purpose: Cloudflare Workers AI is the only generator this app
 * calls. The upstream project kept a second provider and a fallback chain; that complexity earns
 * nothing when there is nothing to fall back to.
 */
enum ImageProvider: string
{
    case Cloudflare = 'cloudflare';

    public function label(): string
    {
        return match ($this) {
            self::Cloudflare => 'Cloudflare Workers AI',
        };
    }
}
