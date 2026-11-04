<?php

namespace App\Services\ImageGeneration;

use Illuminate\Validation\ValidationException;

/**
 * The minimum content bar before a prompt reaches the provider.
 *
 * The provider moderates too; this guard only stops requests that obviously break the product's own
 * limits, so a rejected request never costs a generation from the quota. Ported from `narvia-v1`.
 */
final class ImagePromptGuard
{
    /**
     * @var list<string>
     */
    private const BLOCKED_PATTERNS = [
        '/\b(csam|child\s*porn|child\s*sexual|underage\s*(nude|naked|sex)|minor\s*(nude|naked|sex)|lolicon|shotacon)\b/i',
        '/\b(nude|naked|porn|pornograph\w*|explicit\s*sex|sexual\s*violence|rape|molest\w*)\b/i',
        '/\b(gore|dismember\w*|beheading|mutilat\w*)\b/i',
    ];

    public function assertSafe(string $prompt): void
    {
        foreach (self::BLOCKED_PATTERNS as $pattern) {
            if (preg_match($pattern, $prompt) === 1) {
                throw ValidationException::withMessages([
                    'prompt' => 'The prompt cannot be processed because it breaks the content limits.',
                ]);
            }
        }
    }
}
