<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImageSource;
use App\Enums\ImageStyle;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Jobs\GenerateContentBatchJob;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContentBatchController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $mediaUrlRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $trimmed = trim($value);

            if (
                ! str_starts_with($trimmed, 'http://')
                && ! str_starts_with($trimmed, 'https://')
                && ! str_starts_with($trimmed, '/storage/')
            ) {
                $fail('The media URL must be an HTTP(S) or local storage URL.');
            }
        };

        $validated = $request->validate([
            'reference_type' => ['required', Rule::in(['national', 'local', 'instagram', 'url', 'multi', 'upload'])],
            'format' => ['required', Rule::in(['Single Image', 'Carousel', 'Reels'])],
            'slide_count' => ['nullable', 'integer', 'between:2,5', Rule::requiredIf($request->input('format') === 'Carousel')],
            'image_style' => ['nullable', 'string', Rule::enum(ImageStyle::class)],
            'image_source' => ['nullable', 'string', Rule::enum(ImageSource::class)],
            'custom_instructions' => ['nullable', 'string', 'max:1000'],
            'stance' => ['nullable', 'string', Rule::in(['pro', 'contra'])],
            'uploaded_media' => ['nullable', 'array', 'min:1', 'max:5', Rule::requiredIf($request->input('reference_type') === 'upload')],
            'uploaded_media.*.url' => ['required_with:uploaded_media', 'string', 'max:2048', $mediaUrlRule],
            'uploaded_media.*.kind' => ['required_with:uploaded_media', Rule::in(['image', 'video'])],
            'uploaded_media.*.cover_url' => ['nullable', 'string', 'max:2048', $mediaUrlRule],
            'apply_template' => ['sometimes', 'boolean'],
            'auto_publish_mode' => ['sometimes', 'nullable', Rule::in(['review', 'publish', 'stagger'])],
            'stagger_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1440'],
            'assignments' => ['required', 'array', 'min:1', 'max:20'],
            'assignments.*.account_id' => ['nullable', 'integer'],
            'assignments.*.reference_id' => ['nullable', 'integer'],
            'assignments.*.reference_label' => ['required', 'string', 'max:255'],
            'assignments.*.reference_source' => ['nullable', 'string', 'max:120'],
            'assignments.*.reference_url' => ['nullable', 'url', 'starts_with:http://,https://', 'max:2048'],
            'assignments.*.reference_image' => ['nullable', 'string', 'max:2048', $mediaUrlRule],
            'assignments.*.reference_summary' => ['nullable', 'string', 'max:10000'],
        ]);

        $accountIds = collect($validated['assignments'])
            ->pluck('account_id')
            ->filter(fn (mixed $id): bool => $id !== null)
            ->unique()
            ->values()
            ->all();

        if ($accountIds !== []) {
            $accounts = InstagramAccount::query()
                ->where('user_id', $request->user()->id)
                ->where('status', InstagramAccount::STATUS_CONNECTED)
                ->whereIn('id', $accountIds)
                ->get();

            if ($accounts->count() !== count($accountIds)) {
                return response()->json(['message' => 'Choose connected accounts only.'], 422);
            }
        }

        $uploadedMedia = isset($validated['uploaded_media']) && is_array($validated['uploaded_media'])
            ? array_values(array_map(
                static fn (array $entry): array => [
                    'url' => trim((string) $entry['url']),
                    'kind' => (string) $entry['kind'],
                    'cover_url' => isset($entry['cover_url']) && trim((string) $entry['cover_url']) !== ''
                        ? trim((string) $entry['cover_url'])
                        : null,
                ],
                $validated['uploaded_media'],
            ))
            : null;

        $first = $validated['assignments'][0];
        $defaultReferenceImage = $first['reference_image']
            ?? ($uploadedMedia !== null ? ($uploadedMedia[0]['cover_url'] ?? $uploadedMedia[0]['url']) : null);

        $batch = ContentBatch::query()->create([
            'user_id' => $request->user()->id,
            'title' => $first['reference_label'],
            'reference_type' => $validated['reference_type'],
            'reference_label' => $first['reference_label'],
            'reference_source' => $first['reference_source'] ?? null,
            'reference_url' => $first['reference_url'] ?? null,
            'reference_image' => $defaultReferenceImage,
            'uploaded_media' => $uploadedMedia,
            'reference_summary' => $first['reference_summary'] ?? null,
            'custom_instructions' => isset($validated['custom_instructions']) && trim((string) $validated['custom_instructions']) !== ''
                ? trim((string) $validated['custom_instructions'])
                : null,
            'stance' => $validated['stance'] ?? null,
            'format' => $validated['format'],
            'slide_count' => $validated['slide_count'] ?? ($uploadedMedia !== null && count($uploadedMedia) > 1 ? count($uploadedMedia) : null),
            'image_style' => $validated['format'] === 'Carousel' && $uploadedMedia === null ? ($validated['image_style'] ?? ImageStyle::Photo->value) : null,
            'image_source' => $validated['image_source'] ?? ImageSource::Ai->value,
            'apply_template' => array_key_exists('apply_template', $validated) ? (bool) $validated['apply_template'] : true,
            'auto_publish_mode' => $validated['auto_publish_mode'] ?? 'review',
            'stagger_minutes' => isset($validated['stagger_minutes']) ? (int) $validated['stagger_minutes'] : null,
            'status' => 'queued',
            'total' => count($validated['assignments']),
        ]);

        foreach ($validated['assignments'] as $assignment) {
            $batch->items()->create([
                'instagram_account_id' => $assignment['account_id'] ?? null,
                'reference_id' => $assignment['reference_id'] ?? null,
                'reference_label' => $assignment['reference_label'],
                'reference_source' => $assignment['reference_source'] ?? null,
                'reference_url' => $assignment['reference_url'] ?? null,
                'reference_image' => $assignment['reference_image'] ?? null,
                'reference_summary' => $assignment['reference_summary'] ?? null,
                'status' => 'queued',
            ]);
        }

        GenerateContentBatchJob::dispatch($batch->id);

        return response()->json(['data' => $this->payload($batch->refresh())], 201);
    }

    public function show(Request $request, ContentBatch $batch): JsonResponse
    {
        abort_unless($batch->user_id === $request->user()->id, 404);

        return response()->json(['data' => $this->payload($batch)]);
    }

    public function retry(Request $request, ContentBatch $batch): JsonResponse
    {
        abort_unless($batch->user_id === $request->user()->id, 404);

        $batch->items()->where('status', 'failed')->update([
            'status' => 'queued',
            'error' => null,
        ]);
        $batch->forceFill(['status' => 'queued', 'failed' => 0])->save();
        GenerateContentBatchJob::dispatch($batch->id);

        return response()->json(['data' => $this->payload($batch->refresh())]);
    }

    /** @return array<string, mixed> */
    private function payload(ContentBatch $batch): array
    {
        $batch->load(['items.account', 'items.content.versions', 'items.content.targets']);

        return [
            'id' => $batch->id,
            'title' => $batch->title,
            'reference_type' => $batch->reference_type,
            'format' => $batch->format,
            'status' => $batch->status,
            'total' => $batch->total,
            'slide_count' => $batch->slide_count,
            'image_style' => $batch->image_style,
            'image_source' => $batch->image_source?->value ?? ImageSource::Ai->value,
            'uploaded_media' => $batch->uploaded_media,
            'apply_template' => $batch->apply_template ?? true,
            'auto_publish_mode' => $batch->auto_publish_mode ?? 'review',
            'stagger_minutes' => $batch->stagger_minutes,
            'completed' => $batch->completed,
            'failed' => $batch->failed,
            'created_at' => $batch->created_at?->toIso8601String(),
            'items' => $batch->items->map(fn ($item): array => [
                'id' => $item->id,
                'status' => $item->status,
                'error' => $item->error,
                'reference_label' => $item->reference_label ?? $batch->reference_label,
                'account' => [
                    'id' => $item->account?->id,
                    'handle' => $item->account?->displayHandle(),
                    'template_id' => $item->account?->template_id,
                    'profile_picture_url' => $item->account?->publicProfilePictureUrl(),
                ],
                'content' => $item->content ? ContentResource::make($item->content)->resolve() : null,
            ])->values(),
        ];
    }
}
