<?php

use App\Enums\Sentiment;
use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Raw actor items shaped like a keyword search answer.
 *
 * Shared by the searcher and the endpoint tests; a PHP function only exists once its file is loaded.
 *
 * @return list<array<string, mixed>>
 */
function fakeKeywordItems(string $keyword, int $count): array
{
    $items = [];

    for ($index = 0; $index < $count; $index++) {
        $items[] = [
            'shortCode' => 'KW-'.$index,
            'type' => 'Image',
            'caption' => 'Warga menyebut '.$keyword.' edisi '.$index,
            'likesCount' => 100 + $index,
            'commentsCount' => $index,
            'timestamp' => now()->subHours($index)->toIso8601String(),
            'displayUrl' => 'https://cdn.test/'.$index.'.jpg',
            'hashtags' => ['#'.$keyword],
            'ownerUsername' => 'warta.kalteng',
        ];
    }

    return $items;
}

/**
 * A model answer with one verdict per post, all positive.
 *
 * @param  list<array<string, mixed>>  $items
 * @return array<string, array{sentiment: Sentiment, reason: string}>
 */
function fakeKeywordVerdicts(array $items): array
{
    $verdicts = [];

    foreach ($items as $item) {
        $verdicts[$item['shortCode']] = ['sentiment' => Sentiment::Positive, 'reason' => 'Mentions the keyword neutrally.'];
    }

    return $verdicts;
}

/**
 * Binds a text generator whose answer is a usable draft, for endpoint tests that need no model.
 */
function bindWriter(): void
{
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['headline' => 'H', 'body' => 'B', 'hashtags' => ['#x']];
        }
    });
}
