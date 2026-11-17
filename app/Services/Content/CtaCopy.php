<?php

namespace App\Services\Content;

use RuntimeException;

/**
 * The one CTA contract shared by Create and Sentiment: every invitation points at this post or
 * this account, and nothing else.
 */
final class CtaCopy
{
    public const PROMPT_RULES = <<<'RULES'
- For the CTA slide, invite only one or more of: like this post, comment on this post, share this post, follow this account.
- Every CTA must point to this post or this account.
- "Bagikan" must name "postingan ini" or "konten ini".
- "Ikuti" must name "akun ini".
- Add no other call to action.
- Never write "simak terus", "simak informasi", or "baca selengkapnya".
- Never point to another account, another person, an external site, or a URL.
- Never repeat the account handle; the template draws it.
- Never name the source publication or publisher.
- Never mention the source article, "artikel", "sumber", or "selengkapnya".
- Do not invite the reader to read, open, visit, or find the article.
- Keep the CTA to one short sentence.
RULES;

    /**
     * @var array<string, mixed>
     */
    public const CONTEXT = [
        'target' => 'this_account',
        'allowed' => ['like', 'comment', 'share', 'follow'],
        'share_targets' => ['postingan ini', 'konten ini'],
        'follow_targets' => ['akun ini'],
        'handle_in_template' => true,
        'source_target' => false,
        'forbidden_mentions' => ['source publication', 'article', 'selengkapnya', 'simak', 'URL'],
    ];

    /**
     * @throws RuntimeException when the CTA points away from this post or account.
     */
    public static function validate(string $body, ?string $source = null): void
    {
        $text = trim($body);
        $lower = mb_strtolower($text);

        if ($text === '') {
            throw new RuntimeException('The AI left the CTA slide empty.');
        }

        if (str_contains($lower, 'http') || str_contains($lower, 'www.') || str_contains($text, '@')) {
            throw new RuntimeException('The CTA must not contain a URL or account handle.');
        }

        foreach (['akun lain', 'klik', 'kunjungi', 'baca', 'artikel', 'sumber', 'selengkapnya', 'swipe', 'geser', 'subscribe', 'langganan', 'unduh', 'tautan', 'link', 'bio'] as $forbidden) {
            if (str_contains($lower, $forbidden)) {
                throw new RuntimeException('The CTA must only invite engagement with this account.');
            }
        }

        if ($source !== null && mb_strlen(trim($source)) >= 3 && str_contains($lower, mb_strtolower(trim($source)))) {
            throw new RuntimeException('The CTA must not point to the source publication.');
        }

        if (! preg_match('/\b(sukai|like|komentari|komentar|comment|bagikan|share|ikuti|follow)\b/u', $lower)) {
            throw new RuntimeException('The CTA must invite likes, comments, shares, or follows on this account only.');
        }

        if ((str_contains($lower, 'bagikan') || str_contains($lower, 'share'))
            && ! str_contains($lower, 'postingan ini')
            && ! str_contains($lower, 'konten ini')) {
            throw new RuntimeException('The CTA share must point to this post.');
        }

        if ((str_contains($lower, 'ikuti') || str_contains($lower, 'follow'))
            && ! str_contains($lower, 'akun ini')) {
            throw new RuntimeException('The CTA follow must point to this account.');
        }
    }
}
