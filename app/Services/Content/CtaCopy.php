<?php

namespace App\Services\Content;

use RuntimeException;

/**
 * The closing-slide contract shared by Create and Sentiment.
 *
 * The canvas supplies the "Simpan & Bagikan" button, so the model writes a conclusion title and
 * closing copy, never an engagement instruction. The text still must not point at a source,
 * another account, or a URL.
 */
final class CtaCopy
{
    public const PROMPT_RULES = <<<'RULES'
- The closing slide has a non-empty conclusion title and a non-empty closing text.
- Write the last `slide_headlines` entry as the conclusion title for the closing slide.
- Write the last `slide_bodies` entry as the closing text for the closing slide; it is not a call to action.
- Write the conclusion as a short summary of what the post leaves behind.
- The closing text is two complete sentences, 20 to 35 words, and it names its subject: a person, an institution, or the consequence.
- Never open the closing text with "Ini", "Tersebut", "Hal ini", or "Hal tersebut". A sentence that starts there gives the reader no subject to picture.
- Never end the closing text on a hanging clause: no trailing "yang ...", "untuk ...", "dalam ...", "terkait ...", "sepanjang ... berlangsung", "agar ...".
- Close with what is left after the news: what changes for the reader, for the country, or the step that follows from the facts.
- Correct closing text: "Kesepakatan itu baru berlaku penuh pada 2027, setelah parlemen kedua pihak meratifikasi teks finalnya."
- Wrong closing text: "Unggahan dokumentasi resmi ini merekam dinamika diplomasi sepanjang agenda berlangsung."
- The "Simpan & Bagikan" button is drawn by the template; do not write a button label or an invitation to like, comment, follow, or share.
- Never write "simak terus", "simak informasi", or "baca selengkapnya".
- Never point to another account, another person, an external site, or a URL.
- Never repeat the account handle; the template draws it.
- Never name the source publication or publisher.
- Never mention the source article, "artikel", "sumber", or "selengkapnya".
RULES;

    /**
     * @var array<string, mixed>
     */
    public const CONTEXT = [
        'closing' => true,
        'title_key' => 'slide_headlines[last]',
        'body_key' => 'slide_bodies[last]',
        'button_label' => 'Simpan & Bagikan',
        'target' => 'this_post',
        'handle_in_template' => true,
        'source_target' => false,
        'forbidden_mentions' => ['source publication', 'article', 'selengkapnya', 'simak', 'URL'],
    ];

    /**
     * @throws RuntimeException when the closing copy points away from this post or account.
     */
    public static function validate(string $body, ?string $source = null): void
    {
        $text = trim($body);
        $lower = mb_strtolower($text);

        if ($text === '') {
            throw new RuntimeException('The AI left the closing slide empty.');
        }

        if (str_contains($lower, 'http') || str_contains($lower, 'www.') || str_contains($text, '@')) {
            throw new RuntimeException('The closing text must not contain a URL or account handle.');
        }

        foreach (['akun lain', 'klik', 'kunjungi', 'baca', 'artikel', 'sumber', 'selengkapnya', 'simak', 'swipe', 'geser', 'subscribe', 'langganan', 'unduh', 'tautan', 'link', 'bio'] as $forbidden) {
            if (str_contains($lower, $forbidden)) {
                throw new RuntimeException('The closing text must only refer to this post.');
            }
        }

        if (preg_match('/\b(follow|ikuti|like|sukai|komentari|komentar|bagikan|share)\b/u', $lower) === 1) {
            throw new RuntimeException('The closing text must close the story, not ask for engagement.');
        }

        // A sentence that trails off on a conjunction or a preposition reads as cut in half.
        if (preg_match('/\b(yang|untuk|dalam|dengan|pada|dari|terkait|sepanjang|agar|supaya|karena|sehingga|maupun|serta)\s*[.!?]*$/u', $lower) === 1) {
            throw new RuntimeException('The closing text ends on a hanging clause.');
        }

        // "Ini menutup polemik" has no subject the reader can picture.
        if (preg_match('/^(ini|tersebut|hal ini|hal tersebut)\b/u', $lower) === 1) {
            throw new RuntimeException('The closing text must name its subject.');
        }

        if ($source !== null && mb_strlen(trim($source)) >= 3 && str_contains($lower, mb_strtolower(trim($source)))) {
            throw new RuntimeException('The closing text must not point to the source publication.');
        }
    }
}
