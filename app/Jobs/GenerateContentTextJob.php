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
use App\Services\Content\CtaCopy;
use App\Services\Content\GeneratedCopyNormalizer;
use App\Services\Content\GeneratedCopyValidator;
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

    public int $timeout = 150;

    public function __construct(public readonly int $generationId) {}

    public function handle(
        GoogleAiTextGenerator $generator,
        ?GeneratedCopyNormalizer $normalizer = null,
        ?GeneratedCopyValidator $validator = null,
    ): void {
        $normalizer ??= app(GeneratedCopyNormalizer::class);
        $validator ??= app(GeneratedCopyValidator::class);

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
            $lockedStaticFields = $this->locksStaticFields($generation->content);
            $expectedSlides = $this->slideCount($source);
            $stance = StancePrompt::fromInput($generation->input['stance'] ?? null);

            $output = $generator->generate(
                $this->context($generation, $source, $validator),
                $stance === null ? null : StancePrompt::system($stance),
            );

            $fields = null;
            $violations = [];
            $quality = [];
            $normalizeError = null;

            try {
                $fields = $normalizer->normalize($generation, $source, $output, $lockedStaticFields, $expectedSlides);
                $violations = $validator->uniquenessViolations($generation, $source, $fields);
                $quality = $validator->qualityViolations($generation, $source, $fields, $lockedStaticFields);
                $validator->warnOnWeakCopy($generation, $fields);
            } catch (RuntimeException $exception) {
                $normalizeError = $exception->getMessage();
            }

            if ($normalizeError !== null || $violations !== [] || $quality !== []) {
                // One unified corrective pass: handles normalization errors (CTA, slide count,
                // empty slide) as well as uniqueness and style violations.
                $repairContext = $this->context($generation, $source, $validator);
                $repairContext['repair'] = [
                    'violations' => array_values(array_filter([$normalizeError, ...$violations, ...$quality])),
                    'previous' => $fields ?? $output,
                ];
                $output = $generator->generate(
                    $repairContext,
                    $stance === null ? null : StancePrompt::system($stance),
                );
                $fields = $normalizer->normalize($generation, $source, $output, $lockedStaticFields, $expectedSlides);
                $violations = $validator->uniquenessViolations($generation, $source, $fields);
                $quality = $validator->qualityViolations($generation, $source, $fields, $lockedStaticFields);
            }

            $hardViolations = array_values(array_filter(
                $violations,
                static fn (string $msg): bool => ! str_starts_with($msg, 'The caption repeats a sentence from a slide'),
            ));
            $softCaptionViolations = array_values(array_filter(
                $violations,
                static fn (string $msg): bool => str_starts_with($msg, 'The caption repeats a sentence from a slide'),
            ));

            if ($hardViolations !== []) {
                throw new RuntimeException('The AI repeated copy: '.implode(' ', $hardViolations));
            }

            // Style, drift, and lingering caption-vs-slide overlap after repair are quality signals,
            // not corruption: keep the draft so the operator can review and edit it in the wizard.
            if ($quality !== [] || $softCaptionViolations !== []) {
                Log::warning('The AI copy slipped past the style rules', [
                    'generation' => $generation->id,
                    'stance' => $stance?->value,
                    'violations' => [...$quality, ...$softCaptionViolations],
                ]);
            }

            DB::transaction(function () use ($generation, $source, $fields, $generator): void {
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
                    'show_category' => $source->show_category ?? true,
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
                    'slide_template_enabled' => $source->slide_template_enabled,
                    'slide_hidden_slots' => $source->slide_hidden_slots,
                    'user_edited' => false,
                ]);

                $generation->forceFill([
                    'status' => AiGenerationStatus::Completed,
                    'output' => $fields,
                    'version_id' => $version->id,
                    'error' => null,
                    'provider' => $generator->activeProvider(),
                    'model' => $generator->activeModel(),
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

    /**
     * Ensures the generation row never stays stuck in `processing` if the worker kills the job on timeout.
     */
    public function failed(?Throwable $exception): void
    {
        $generation = ContentGeneration::query()->find($this->generationId);

        if (! $generation instanceof ContentGeneration) {
            return;
        }

        if (! in_array($generation->status, [AiGenerationStatus::Pending, AiGenerationStatus::Processing], true)) {
            return;
        }

        $message = $exception instanceof Throwable && trim($exception->getMessage()) !== ''
            ? $this->sanitize($exception->getMessage())
            : 'The AI text generation job timed out.';

        $generation->forceFill([
            'status' => AiGenerationStatus::Failed,
            'error' => $message,
        ])->save();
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
    protected function context(
        ContentGeneration $generation,
        ContentVersion $source,
        ?GeneratedCopyValidator $validator = null,
    ): array {
        $validator ??= app(GeneratedCopyValidator::class);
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
                'claim' => $validator->claim($source),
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

    /**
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

    protected function slideCount(ContentVersion $source): int
    {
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
        $apiKey = config('services.ninerouter.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $message = str_replace($apiKey, '[REDACTED]', $message);
        }

        return Str::limit($message, 2000);
    }
}
