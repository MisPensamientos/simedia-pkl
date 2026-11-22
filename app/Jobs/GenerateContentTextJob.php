<?php

namespace App\Jobs;

use App\Enums\AiGenerationStatus;
use App\Enums\ContentType;
use App\Enums\Stance;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\ContentVersion;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\Content\BannedPhrases;
use App\Services\Content\CtaCopy;
use App\Services\Content\TextUniqueness;
use App\Services\Sentiment\StancePrompt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Runs one AI text request and stores the result as an AI version.
 *
 * The AI version is never selected automatically. The job only creates a candidate; the operator
 * picks it through the wizard, exactly as `narvia-v1` does.
 */
class GenerateContentTextJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public readonly int $generationId) {}

    public function handle(GoogleAiTextGenerator $generator): void
    {
        $generation = ContentGeneration::query()
            ->with(['content'])
            ->find($this->generationId);

        if ($generation === null) {
            Log::warning('GenerateContentTextJob: generation not found, skipped.', [
                'generation_id' => $this->generationId,
            ]);

            return;
        }

        if ($generation->status !== AiGenerationStatus::Pending) {
            return;
        }

        $generation->forceFill(['status' => AiGenerationStatus::Processing])->save();

        try {
            $source = $this->sourceVersion($generation);

            $stance = StancePrompt::fromInput($generation->input['stance'] ?? null);
            $output = $generator->generate(
                $this->context($generation, $source),
                $stance === null ? null : StancePrompt::system($stance),
            );
            $fields = $this->normalizeOutput($generation, $source, $output);
            $violations = $this->uniquenessViolations($generation, $source, $fields);
            $quality = $this->qualityViolations($generation, $source, $fields);
            $this->warnOnWeakCopy($generation, $fields);

            if ($violations !== [] || $quality !== []) {
                // One corrective pass: the model gets the offending fields and the rule it broke.
                $repairContext = $this->context($generation, $source);
                $repairContext['repair'] = [
                    'violations' => [...$violations, ...$quality],
                    'previous' => $fields,
                ];
                $output = $generator->generate(
                    $repairContext,
                    $stance === null ? null : StancePrompt::system($stance),
                );
                $fields = $this->normalizeOutput($generation, $source, $output);
                $violations = $this->uniquenessViolations($generation, $source, $fields);
                $quality = $this->qualityViolations($generation, $source, $fields);
            }

            if ($violations !== []) {
                throw new RuntimeException('The AI repeated copy: '.implode(' ', $violations));
            }

            // Style and drift are quality signals, not corruption: keep the draft and say so.
            if ($quality !== []) {
                Log::warning('The AI copy slipped past the style rules', [
                    'generation' => $generation->id,
                    'stance' => $stance?->value,
                    'violations' => $quality,
                ]);
            }

            DB::transaction(function () use ($generation, $source, $fields): void {
                $content = $generation->content;
                $count = $content->versions()->where('source', VersionSource::Ai)->count() + 1;

                $version = $content->versions()->create([
                    'label' => 'Versi AI #'.$count,
                    'source' => VersionSource::Ai,
                    'headline' => $fields['headline'],
                    'caption' => $fields['caption'],
                    'hashtags' => $fields['hashtags'],
                    'supporting_text' => $fields['supporting_text'],
                    'cover_category' => $fields['cover_category'],
                    'cover_handle' => $source->cover_handle,
                    'photo_credit' => $source->photo_credit,
                    'show_source' => $source->show_source ?? false,
                    'credit_in_caption' => $source->credit_in_caption ?? false,
                    'slide_headlines' => $fields['slide_headlines'],
                    'slide_bodies' => $fields['slide_bodies'],
                    'slide_visual_briefs' => $fields['slide_visual_briefs'],
                    'slide_media_urls' => $source->slide_media_urls,
                    'slide_framings' => $source->slide_framings,
                    'slide_media_types' => $source->slide_media_types,
                    'slide_clips' => $source->slide_clips,
                    'slide_audio' => $source->slide_audio,
                    'slide_covers' => $source->slide_covers,
                    'slide_cover_selected' => $source->slide_cover_selected,
                    'user_edited' => false,
                ]);

                $generation->forceFill([
                    'status' => AiGenerationStatus::Completed,
                    'output' => $fields,
                    'version_id' => $version->id,
                    'error' => null,
                    'provider' => 'river',
                    'model' => config('services.river.model'),
                ])->save();
            });
        } catch (Throwable $exception) {
            $generation->forceFill([
                'status' => AiGenerationStatus::Failed,
                'error' => $this->sanitize($exception->getMessage()),
            ])->save();

            Log::warning('GenerateContentTextJob failed', [
                'generation_id' => $generation->id,
                'message' => $this->sanitize($exception->getMessage()),
            ]);
        }
    }

    protected function sourceVersion(ContentGeneration $generation): ContentVersion
    {
        $versionId = $generation->input['version_id'] ?? null;
        $source = $versionId === null
            ? null
            : ContentVersion::query()->where('content_id', $generation->content_id)->find($versionId);

        if (! $source instanceof ContentVersion) {
            throw new RuntimeException('The AI source version was not found.');
        }

        return $source;
    }

    /**
     * @return array<string, mixed>
     */
    protected function context(ContentGeneration $generation, ContentVersion $source): array
    {
        $content = $generation->content;
        $slideCount = $this->slideCount($source);
        $stance = StancePrompt::fromInput($generation->input['stance'] ?? null);

        return [
            'scope' => $generation->scope,
            'stance' => $generation->input['stance'] ?? null,
            'instructions' => $generation->input['instructions'] ?? null,
            'content' => [
                'title' => $content->title,
                'content_type' => $content->content_type->value,
                'aspect' => $content->aspect->value,
                'slide_count' => $slideCount,
                'news_source' => $content->news_source,
                'news_url' => $content->news_url,
            ],
            'news' => [
                'title' => $content->title,
                'summary' => $source->supporting_text,
                'source' => $content->news_source,
                'url' => $content->news_url,
            ],
            'story' => [
                'title' => $content->title,
                'summary' => $source->supporting_text,
                // The one sentence both stances argue about; without it the copy opened side topics.
                'claim' => $this->claim($source),
                'source' => $content->news_source,
                'url' => $content->news_url,
            ],
            'slide_contexts' => $this->slideContexts($content->content_type, $slideCount, $stance),
            'slide_roles' => $this->slideRoles($content->content_type, $slideCount),
            'locked_fields' => $this->locksStaticFields($content) ? ['cover_category', 'supporting_text'] : [],
            'cta' => CtaCopy::CONTEXT,
            'current' => [
                'headline' => $source->headline,
                'caption' => $source->caption,
                'hashtags' => $source->hashtags,
                'supporting_text' => $source->supporting_text,
                'cover_category' => $source->cover_category,
                'slide_headlines' => $source->slide_headlines,
                'slide_bodies' => $source->slide_bodies,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function uniquenessViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        if ($generation->content->content_type !== ContentType::Carousel) {
            return [];
        }

        if ($generation->scope === 'caption') {
            return (new TextUniqueness)->captionViolations(
                (string) ($fields['caption'] ?? ''),
                array_map('strval', [...($source->slide_headlines ?? []), ...($source->slide_bodies ?? [])]),
            );
        }

        if (! in_array($generation->scope, ['all', 'slides'], true)) {
            return [];
        }

        $uniqueness = new TextUniqueness;

        return array_values(array_unique($uniqueness->violations(
            array_values(array_map('strval', $fields['slide_headlines'] ?? [])),
            array_values(array_map('strval', $fields['slide_bodies'] ?? [])),
            (string) ($fields['caption'] ?? ''),
            array_values(array_map('strval', $fields['hashtags'] ?? [])),
        )));
    }

    /**
     * Style rules the prompt asks for and the model still breaks: stock phrases, an empty cover
     * body, and slide bodies that run long. Kept separate from the repetition check because these
     * are chances to improve the draft, not reasons to throw it away.
     *
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function qualityViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        return [
            ...$this->styleViolations($generation, $source, $fields),
            ...$this->driftViolations($generation, $source, $fields),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function styleViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        $headlines = array_values(array_map('strval', $fields['slide_headlines'] ?? []));
        $bodies = array_values(array_map('strval', $fields['slide_bodies'] ?? []));

        $violations = (new BannedPhrases)->violations([
            'headline' => (string) ($fields['headline'] ?? ''),
            'opening' => $this->locksStaticFields($generation->content) ? '' : (string) ($fields['supporting_text'] ?? ''),
            'slide' => [...$headlines, ...$bodies],
            'caption' => (string) ($fields['caption'] ?? ''),
        ]);

        if ($generation->content->content_type !== ContentType::Carousel || $generation->scope === 'caption') {
            return $violations;
        }

        if (in_array($generation->scope, ['all', 'slides'], true) && trim($bodies[0] ?? '') === '') {
            $violations[] = 'The cover slide has no body. Write one complete sentence for it.';
        }

        foreach ($bodies as $index => $body) {
            $words = array_values(array_filter(preg_split('/\s+/u', trim($body)) ?: []));

            if (count($words) > 35) {
                $violations[] = 'Slide '.($index + 1).' runs to '.count($words).' words. Keep a slide body under 35 words.';
            }
        }

        return $violations;
    }

    /**
     * Slides that stopped naming anyone the source names. Only stance drafts carry a claim to keep
     * to; a news draft is free to widen out.
     *
     * @param  array<string, mixed>  $fields
     * @return list<string>
     */
    private function driftViolations(ContentGeneration $generation, ContentVersion $source, array $fields): array
    {
        if (StancePrompt::fromInput($generation->input['stance'] ?? null) === null) {
            return [];
        }

        if ($generation->content->content_type !== ContentType::Carousel || $generation->scope === 'caption') {
            return [];
        }

        return (new TextUniqueness)->driftViolations(
            array_values(array_map('strval', $fields['slide_bodies'] ?? [])),
            $this->claim($source).' '.(string) $source->supporting_text,
        );
    }

    /**
     * The slide plan, which changes with the stance.
     *
     * Two stances given the same plan produce the same narrative with a different verb; giving each
     * its own questions is what makes the pair readable side by side.
     *
     * @return array<int, array{index: int, role: string, focus: string}>
     */
    private function slideContexts(ContentType $type, int $count, ?Stance $stance = null): array
    {
        if ($type === ContentType::SingleImage) {
            return [['index' => 0, 'role' => 'single', 'focus' => $this->focusPlan($stance)[0]]];
        }

        if ($type !== ContentType::Carousel) {
            return [];
        }

        $plan = $this->focusPlan($stance);
        $contexts = [];

        for ($index = 0; $index < $count; $index++) {
            $role = $index === 0 ? 'cover' : ($index === $count - 1 ? 'cta' : 'content');
            $focus = match ($role) {
                'cover' => $plan[0],
                'cta' => $plan[3],
                default => $plan[1 + (($index - 1) % 2)],
            };

            $contexts[] = ['index' => $index, 'role' => $role, 'focus' => $focus];
        }

        return $contexts;
    }

    /**
     * Cover, two content angles, closing — per stance.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function focusPlan(?Stance $stance): array
    {
        return match ($stance) {
            Stance::Pro => [
                'the action the actor took, with its figure',
                'who gains from it and what changes for them',
                'the detail that proves the action happened',
                'the condition the actor must still meet',
            ],
            Stance::Contra => [
                'the claim being rejected, in one clause',
                'the demand left unanswered and who carries the cost',
                'the promise without a deadline, figure, or proof',
                'what would have to be shown for the claim to hold',
            ],
            default => [
                'the main development',
                'a different supporting fact',
                'another distinct consequence',
                'the closing consequence',
            ],
        };
    }

    /** The one sentence both stances argue about. */
    private function claim(ContentVersion $source): string
    {
        $text = trim((string) ($source->supporting_text ?? ''));

        if ($text === '') {
            $text = trim((string) $source->headline);
        }

        $first = trim((string) (preg_split('/(?<=[.!?])\s+/u', $text)[0] ?? $text));

        return mb_substr($first !== '' ? $first : $text, 0, 240);
    }

    /**
     * The slide roles the model has to preserve.
     *
     * @return array<int, string>
     */
    protected function slideRoles(ContentType $type, int $count): array
    {
        if ($type !== ContentType::Carousel || $count < 1) {
            return $type === ContentType::SingleImage ? ['single'] : [];
        }

        return [
            'cover',
            ...array_fill(0, max(0, $count - 2), 'content'),
            'cta',
        ];
    }

    /**
     * @param  array<string, mixed>  $output
     * @return array<string, mixed>
     */
    protected function normalizeOutput(ContentGeneration $generation, ContentVersion $source, array $output): array
    {
        $scope = $generation->scope;
        $isCarousel = $generation->content->content_type === ContentType::Carousel;
        $lockedStaticFields = $this->locksStaticFields($generation->content);

        $fields = [
            'headline' => $source->headline,
            'caption' => $source->caption,
            'hashtags' => $source->hashtags ?? [],
            'supporting_text' => $source->supporting_text,
            'cover_category' => $source->cover_category,
            'slide_headlines' => $source->slide_headlines,
            'slide_bodies' => $source->slide_bodies,
            'slide_visual_briefs' => $source->slide_visual_briefs,
        ];

        if ($scope === 'all' || $scope === 'caption') {
            if (! isset($output['caption']) || ! is_string($output['caption'])) {
                throw new RuntimeException('The AI returned no caption.');
            }

            if (mb_strlen($output['caption']) > 2200) {
                throw new RuntimeException('The AI caption exceeds 2200 characters.');
            }

            $fields['caption'] = $output['caption'];

            if (array_key_exists('hashtags', $output)) {
                $fields['hashtags'] = $this->normalizeHashtags($this->stringArray($output['hashtags'], 'hashtags'));
            }
        }

        if ($scope === 'all') {
            if (! isset($output['headline']) || ! is_string($output['headline']) || trim($output['headline']) === '') {
                throw new RuntimeException('The AI returned no headline.');
            }

            $fields['headline'] = $output['headline'];

            if (! $lockedStaticFields) {
                if (! isset($output['supporting_text']) || ! is_string($output['supporting_text']) || trim($output['supporting_text']) === '') {
                    throw new RuntimeException('The AI returned no opening text.');
                }

                $fields['supporting_text'] = $output['supporting_text'];
            }

            if (! array_key_exists('hashtags', $output)) {
                throw new RuntimeException('The AI returned no hashtags.');
            }

            $fields['hashtags'] = $this->normalizeHashtags($this->stringArray($output['hashtags'], 'hashtags'));

            if ($fields['hashtags'] === []) {
                throw new RuntimeException('The AI returned no hashtags.');
            }

            if (! $lockedStaticFields && array_key_exists('cover_category', $output) && $output['cover_category'] !== null) {
                if (! is_string($output['cover_category']) || mb_strlen($output['cover_category']) > 24) {
                    throw new RuntimeException('The AI category label is invalid.');
                }

                $fields['cover_category'] = $output['cover_category'];
            }
        }

        if (($scope === 'all' || $scope === 'slides') && $isCarousel) {
            $expected = $this->slideCount($source);

            if ($expected < 1) {
                throw new RuntimeException('This content has no slides to generate.');
            }

            $headlines = $this->stringArray($output['slide_headlines'] ?? null, 'slide_headlines');
            $bodies = $this->stringArray($output['slide_bodies'] ?? null, 'slide_bodies');

            if (count($headlines) !== $expected || count($bodies) !== $expected) {
                throw new RuntimeException('The AI slide count does not match the content.');
            }

            // The cover title is the shared headline and the CTA has no title of its own, so only the
            // slides that always carry copy are checked. A blank CTA body would block the Detail step.
            for ($index = 1; $index < $expected - 1; $index++) {
                if (trim($headlines[$index]) === '' || trim($bodies[$index]) === '') {
                    throw new RuntimeException('The AI left a content slide empty.');
                }
            }

            if (trim($headlines[$expected - 1]) === '') {
                throw new RuntimeException('The AI left the closing title empty.');
            }

            if (trim($bodies[$expected - 1]) === '') {
                throw new RuntimeException('The AI left the closing slide empty.');
            }

            CtaCopy::validate($bodies[$expected - 1], $generation->content->news_source);

            $fields['slide_headlines'] = $headlines;
            $fields['slide_bodies'] = $bodies;

            // Keep the previous briefs when the model returns none: losing them would silently
            // push the image prompt back to the Indonesian copy.
            $briefs = $this->visualBriefs($output['slide_visual_briefs'] ?? null, $expected);

            if ($briefs !== null) {
                $fields['slide_visual_briefs'] = $briefs;
            }
        }

        return $fields;
    }

    /**
     * The copy brief asks for a structured caption and complete sentences. Nothing fails when the
     * model ignores it — the draft is still usable — but the log records it so the prompt can be
     * judged on real output instead of on hope.
     *
     * @param  array<string, mixed>  $fields
     */
    private function warnOnWeakCopy(ContentGeneration $generation, array $fields): void
    {
        $caption = $fields['caption'] ?? null;

        if (is_string($caption) && trim($caption) !== '') {
            $caption = trim($caption);
            $length = mb_strlen($caption);
            $blocks = count(array_filter(
                preg_split('/\R{2,}/u', $caption) ?: [],
                static fn (string $block): bool => trim($block) !== '',
            ));

            if ($length < 500 || $blocks < 3) {
                Log::warning('GenerateContentTextJob: the caption is thinner than the brief asks for.', [
                    'generation_id' => $generation->id,
                    'length' => $length,
                    'blocks' => $blocks,
                ]);
            }
        }

        $dangling = [];

        foreach ((array) ($fields['slide_bodies'] ?? []) as $index => $body) {
            if (is_string($body) && preg_match('/\b(yang|untuk|dalam|dengan|pada|dari|terkait|sepanjang|agar|supaya|karena|sehingga|maupun|serta)\s*[.!?]*$/u', mb_strtolower(trim($body))) === 1) {
                $dangling[] = $index;
            }
        }

        if ($dangling !== []) {
            Log::warning('GenerateContentTextJob: a slide ends on a hanging clause.', [
                'generation_id' => $generation->id,
                'slides' => $dangling,
            ]);
        }
    }

    /**
     * The English visual briefs the image builder prefers over the Indonesian story copy.
     *
     * A missing, short, or malformed list is not a failure: the builder falls back to the copy, so
     * a text generation that predates the field still produces a usable draft.
     *
     * @return list<string>|null
     */
    private function visualBriefs(mixed $value, int $expected): ?array
    {
        if (! is_array($value) || count($value) !== $expected) {
            return null;
        }

        $briefs = [];

        foreach ($value as $entry) {
            if (! is_string($entry)) {
                return null;
            }

            $briefs[] = Str::limit(trim((string) preg_replace('/\s+/', ' ', $entry)), 400, '');
        }

        return $briefs;
    }

    /**
     * @return array<int, string>
     */
    protected function stringArray(mixed $value, string $field): array
    {
        if (! is_array($value)) {
            throw new RuntimeException("The AI field {$field} is invalid.");
        }

        $result = [];

        foreach ($value as $entry) {
            if (! is_string($entry)) {
                throw new RuntimeException("The AI field {$field} is invalid.");
            }

            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Hashtags have to leave the job as `#PascalCase`, without spaces, no matter what the model
     * returns. The model drops the `#` often enough (temperature 0.7) that the format is fixed here
     * instead of being trusted to the prompt.
     *
     * @param  list<string>  $tags
     * @return list<string>
     */
    protected function normalizeHashtags(array $tags): array
    {
        $normalized = [];

        foreach ($tags as $tag) {
            $words = array_values(array_filter(
                preg_split('/\s+/u', trim((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $tag))) ?: [],
                static fn (string $word): bool => $word !== '',
            ));

            if ($words === []) {
                continue;
            }

            // A single word keeps the model's casing (`#harbour` stays lowercase); several words are
            // joined into one PascalCase tag so a space cannot split a hashtag in half.
            $clean = count($words) === 1
                ? $words[0]
                : implode('', array_map(
                    static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1),
                    $words,
                ));

            $key = mb_strtolower($clean);

            if (mb_strlen($clean) < 3 || isset($normalized[$key])) {
                continue;
            }

            $normalized[$key] = '#'.$clean;
        }

        return array_slice(array_values($normalized), 0, 8);
    }

    protected function slideCount(ContentVersion $source): int
    {
        // `slide_bodies` is positional and keeps the CTA slot. The frontend omits an empty CTA
        // headline, so counting headlines first would under-count a valid carousel.
        if (is_array($source->slide_bodies)) {
            return count($source->slide_bodies);
        }

        if (is_array($source->slide_headlines)) {
            return count($source->slide_headlines);
        }

        return 0;
    }

    private function locksStaticFields(Content $content): bool
    {
        return $content->targets()->where('template_id', 'simedia-carousel-instadeck')->exists();
    }

    protected function sanitize(string $message): string
    {
        $apiKey = config('services.google_ai.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return Str::limit($message, 2000);
    }
}
