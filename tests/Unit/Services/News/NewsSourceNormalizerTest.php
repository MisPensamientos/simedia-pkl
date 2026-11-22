<?php

use App\Services\News\NewsSourceNormalizer;
use Tests\TestCase;

uses(TestCase::class);

function newsCandidate(string $title, string $url, int $minutesAgo = 0): array
{
    return [
        'title' => $title,
        'url' => $url,
        'date' => now()->subMinutes($minutesAgo)->toRssString(),
        'snippet' => '',
        'imageUrl' => null,
    ];
}

test('regional Tribunnews articles are recognised and listing pages are rejected', function () {
    $normalizer = new NewsSourceNormalizer;

    expect($normalizer->sourceForUrl('https://banjarmasin.tribunnews.com/2026/11/22/berita-lokal'))->toBe('Tribunnews')
        ->and($normalizer->isArticleUrl('https://banjarmasin.tribunnews.com/2026/11/22/berita-lokal'))->toBeTrue()
        ->and($normalizer->isArticleUrl('https://banjarmasin.tribunnews.com/tag/banjarmasin'))->toBeFalse()
        ->and($normalizer->isArticleUrl('https://banjarmasin.tribunnews.com/2026/11'))->toBeFalse()
        ->and($normalizer->isArticleUrl('https://banjarmasin.tribunnews.com/kalsel/1384909/berita-lokal'))->toBeTrue()
        ->and($normalizer->normalizeImageUrl('https://asset-2.tstatic.net/banjarmasin/foto/bank/images/foto.jpg'))->not->toBeNull();
});

test('twenty items are balanced across Antara, Detik, and Tribunnews', function () {
    $candidates = [];

    for ($i = 1; $i <= 10; $i++) {
        $candidates[] = newsCandidate('Antara '.$i, 'https://www.antaranews.com/berita/'.(1000 + $i).'/a'.$i, $i);
        $candidates[] = newsCandidate('Detik '.$i, 'https://www.detik.com/jabar/berita/d-'.(2000 + $i).'/a'.$i, $i);
        $candidates[] = newsCandidate('Tribun '.$i, 'https://banjarmasin.tribunnews.com/2026/11/'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'/a'.$i, $i);
    }

    $result = (new NewsSourceNormalizer)->normalize($candidates, [
        'key' => 'national',
        'scope' => 'national',
        'location_id' => null,
        'category' => 'Nasional',
    ]);

    expect($result['items'])->toHaveCount(20)
        ->and(array_sum($result['source_counts']))->toBe(20)
        ->and($result['source_counts'])->toHaveKeys(['Antara', 'Detik', 'Tribunnews'])
        ->and(max($result['source_counts']))->toBeLessThanOrEqual(7);
});

test('pickBalanced also defaults to twenty', function () {
    $items = [];

    for ($i = 1; $i <= 30; $i++) {
        $items[] = [
            'source' => ['Antara', 'Detik', 'Tribunnews'][$i % 3],
            'published_at' => now()->subMinutes($i)->toIso8601String(),
        ];
    }

    expect((new NewsSourceNormalizer)->pickBalanced($items)['items'])->toHaveCount(20);
});
