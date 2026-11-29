<?php

use App\Enums\Stance;
use App\Services\Content\ContentCopyPrompt;
use App\Services\Sentiment\StancePrompt;

test('the copy prompt asks for a structured, self-contained caption', function () {
    $prompt = ContentCopyPrompt::system();

    expect($prompt)->toContain('600 to 1400 characters')
        ->and($prompt)->toContain('• ')
        ->and($prompt)->toContain('Never use emojis or emoticons anywhere in the caption.')
        ->and($prompt)->not->toContain('📌 ')
        ->and($prompt)->toContain('blank line')
        ->and($prompt)->toContain('open question')
        ->and($prompt)->toContain('must make sense without the slides')
        ->and($prompt)->toContain('dangling sentence');
});

test('the copy prompt bans the phrases that made the copy read as generated', function () {
    $prompt = ContentCopyPrompt::system();

    expect($prompt)->toContain('"di tengah"')
        ->and($prompt)->toContain('"tak hanya"')
        ->and($prompt)->toContain('"perlu diketahui"')
        ->and($prompt)->toContain('Never open two slides with the same word');
});

test('a sentiment draft carries the same voice and caption contract', function () {
    $prompt = StancePrompt::system(Stance::Contra);

    expect($prompt)->toContain(ContentCopyPrompt::VOICE_RULES)
        ->and($prompt)->toContain(ContentCopyPrompt::CAPTION_RULES)
        ->and($prompt)->toContain('Thesis you reject');
});

test('the prompt asks for sentence case and a filled cover', function () {
    expect(ContentCopyPrompt::system())
        ->toContain('Indonesian sentence case')
        ->toContain('every slide, including the cover, needs a body');
});

test('sanitizeCaption replaces leading list emojis with bullets and strips inline emojis', function () {
    $raw = "Paragraf pembuka berita 🔥 hari ini.\n\n📌 Fakta pertama tercatat di Bandung.\n✅ Fakta kedua juga penting.\n\nApakah kamu setuju? 🤔";

    expect(ContentCopyPrompt::sanitizeCaption($raw))
        ->toBe("Paragraf pembuka berita hari ini.\n\n• Fakta pertama tercatat di Bandung.\n• Fakta kedua juga penting.\n\nApakah kamu setuju?");
});
