<?php

namespace App\Jobs;

use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\ContentBatchItem;
use App\Services\Ai\RiverTextGenerator;
use App\Services\Content\CtaCopy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Generates one draft per account from the batch's single reference. */
class GenerateContentBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $batchId) {}

    public function handle(RiverTextGenerator $generator): void
    {
        $batch = ContentBatch::query()->with('items.account')->find($this->batchId);

        if ($batch === null) {
            return;
        }

        $batch->forceFill(['status' => 'running'])->save();

        foreach ($batch->items as $item) {
            if ($item->status === 'completed') {
                continue;
            }

            $this->generateItem($batch, $item, $generator);
        }

        $batch->refresh();
        $completed = $batch->items()->where('status', 'completed')->count();
        $failed = $batch->items()->where('status', 'failed')->count();
        $status = match (true) {
            $failed === 0 => 'completed',
            $completed === 0 => 'failed',
            default => 'partial',
        };

        $batch->forceFill([
            'status' => $status,
            'completed' => $completed,
            'failed' => $failed,
        ])->save();
    }

    private function generateItem(ContentBatch $batch, ContentBatchItem $item, RiverTextGenerator $generator): void
    {
        $item->forceFill(['status' => 'running', 'error' => null])->save();

        try {
            $account = $item->account;
            $format = $batch->format === ContentType::Carousel->value ? ContentType::Carousel : ContentType::SingleImage;
            $slideCount = $format === ContentType::Carousel ? (int) ($batch->slide_count ?? 3) : 1;
            $referenceLabel = $item->reference_label ?? $batch->reference_label;
            $referenceSummary = $item->reference_summary ?? $batch->reference_summary;
            $referenceUrl = $item->reference_url ?? $batch->reference_url;
            $referenceImage = $item->reference_image ?? $batch->reference_image;
            $output = $generator->generate([
                'scope' => 'all',
                'reference' => [
                    'type' => $batch->reference_type,
                    'title' => $referenceLabel,
                    'summary' => $referenceSummary,
                    'url' => $referenceUrl,
                ],
                'account' => [
                    'handle' => $account?->displayHandle(),
                    'location' => $account?->location,
                ],
                'content' => [
                    'content_type' => $format->value,
                    'slide_count' => $slideCount,
                ],
                'slide_roles' => $slideCount === 1 ? ['single'] : ['cover', ...array_fill(0, max(0, $slideCount - 2), 'content'), 'cta'],
                'cta' => CtaCopy::CONTEXT,
            ]);

            $headline = $this->text($output['headline'] ?? null, 'headline');
            $caption = $this->text($output['caption'] ?? null, 'caption');
            $opening = $this->text($output['supporting_text'] ?? null, 'supporting_text');
            $category = mb_substr((string) ($output['cover_category'] ?? 'NEWS'), 0, 24);
            $hashtags = $this->tags($output['hashtags'] ?? []);

            $slideHeadlines = null;
            $slideBodies = null;
            $slideMediaUrls = $referenceImage ? [$referenceImage] : null;
            if ($format === ContentType::Carousel) {
                $slideHeadlines = $this->strings($output['slide_headlines'] ?? null, $slideCount);
                $slideBodies = $this->strings($output['slide_bodies'] ?? null, $slideCount);

                if (trim($slideHeadlines[$slideCount - 1]) === '') {
                    throw new RuntimeException('The AI left the closing title empty.');
                }

                CtaCopy::validate($slideBodies[$slideCount - 1]);
                $slideMediaUrls = $referenceImage ? array_fill(0, $slideCount, $referenceImage) : null;
            }

            DB::transaction(function () use ($batch, $item, $account, $format, $headline, $caption, $opening, $category, $hashtags, $slideHeadlines, $slideBodies, $slideMediaUrls, $referenceLabel, $referenceImage, $referenceUrl): void {
                $content = new Content([
                    'batch_id' => $batch->id,
                    'title' => $referenceLabel,
                    'content_type' => $format,
                    'aspect' => '4/5',
                    'media_url' => $referenceImage,
                    'news_source' => $batch->reference_type,
                    'news_url' => $referenceUrl,
                ]);
                $content->user_id = $batch->user_id;
                $content->save();

                $version = $content->versions()->create([
                    'label' => 'Versi AI #1',
                    'source' => VersionSource::Ai,
                    'headline' => $headline,
                    'caption' => $caption,
                    'hashtags' => $hashtags,
                    'supporting_text' => $opening,
                    'cover_category' => $category,
                    'cover_handle' => $account?->displayHandle(),
                    'slide_headlines' => $slideHeadlines,
                    'slide_bodies' => $slideBodies,
                    'slide_media_urls' => $slideMediaUrls,
                    'user_edited' => false,
                ]);

                $content->forceFill(['selected_version_id' => $version->id])->save();

                if ($account !== null) {
                    $content->targets()->create([
                        'instagram_account_id' => $account->id,
                        'template_id' => $account->template_id,
                        'media_urls' => $slideMediaUrls,
                    ]);
                }

                $item->forceFill([
                    'content_id' => $content->id,
                    'status' => 'completed',
                ])->save();
            });
        } catch (Throwable $exception) {
            $item->forceFill([
                'status' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 2000),
            ])->save();

            Log::warning('GenerateContentBatchJob item failed', [
                'batch_id' => $batch->id,
                'item_id' => $item->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function text(mixed $value, string $field): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new RuntimeException("The AI returned no {$field}.");
        }

        return $value;
    }

    private function tags(mixed $value): array
    {
        if (! is_array($value)) {
            throw new RuntimeException('The AI returned no hashtags.');
        }

        $tags = array_values(array_filter($value, fn (mixed $tag): bool => is_string($tag) && $tag !== ''));

        if ($tags === []) {
            throw new RuntimeException('The AI returned no hashtags.');
        }

        return $tags;
    }

    /** @return array<int, string> */
    private function strings(mixed $value, int $count): array
    {
        if (! is_array($value) || count($value) !== $count) {
            throw new RuntimeException('The AI returned the wrong slide count.');
        }

        return array_map(fn (mixed $entry): string => is_string($entry) ? $entry : '', $value);
    }
}
