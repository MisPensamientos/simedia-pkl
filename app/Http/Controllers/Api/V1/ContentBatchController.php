<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImageStyle;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ContentResource;
use App\Jobs\GenerateContentBatchJob;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContentBatchController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reference_type' => ['required', Rule::in(['national', 'local', 'instagram', 'url'])],
            'format' => ['required', Rule::in(['Single Image', 'Carousel'])],
            'slide_count' => ['nullable', 'integer', 'between:2,5', Rule::requiredIf($request->input('format') === 'Carousel')],
            'image_style' => ['nullable', 'string', Rule::enum(ImageStyle::class)],
            'custom_instructions' => ['nullable', 'string', 'max:1000'],
            'assignments' => ['required', 'array', 'min:1', 'max:20'],
            'assignments.*.account_id' => ['required', 'integer', 'distinct'],
            'assignments.*.reference_id' => ['nullable', 'integer'],
            'assignments.*.reference_label' => ['required', 'string', 'max:255'],
            'assignments.*.reference_source' => ['nullable', 'string', 'max:120'],
            'assignments.*.reference_url' => ['nullable', 'url', 'starts_with:http://,https://', 'max:2048'],
            'assignments.*.reference_image' => ['nullable', 'url', 'starts_with:http://,https://', 'max:2048'],
            'assignments.*.reference_summary' => ['nullable', 'string', 'max:10000'],
        ]);

        $accountIds = collect($validated['assignments'])->pluck('account_id')->all();
        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->whereIn('id', $accountIds)
            ->get();

        if ($accounts->count() !== count($accountIds)) {
            return response()->json(['message' => 'Choose connected accounts only.'], 422);
        }

        if (in_array($validated['reference_type'], ['national', 'url'], true)) {
            $first = $validated['assignments'][0];

            foreach ($validated['assignments'] as $assignment) {
                if (($assignment['reference_label'] ?? null) !== $first['reference_label']) {
                    return response()->json(['message' => 'This batch mode uses one shared reference for all accounts.'], 422);
                }
            }
        }

        $first = $validated['assignments'][0];
        $batch = ContentBatch::query()->create([
            'user_id' => $request->user()->id,
            'title' => $first['reference_label'],
            'reference_type' => $validated['reference_type'],
            'reference_label' => $first['reference_label'],
            'reference_source' => $first['reference_source'] ?? null,
            'reference_url' => $first['reference_url'] ?? null,
            'reference_image' => $first['reference_image'] ?? null,
            'reference_summary' => $first['reference_summary'] ?? null,
            'custom_instructions' => isset($validated['custom_instructions']) && trim((string) $validated['custom_instructions']) !== ''
                ? trim((string) $validated['custom_instructions'])
                : null,
            'format' => $validated['format'],
            'slide_count' => $validated['slide_count'] ?? null,
            'image_style' => $validated['format'] === 'Carousel' ? ($validated['image_style'] ?? ImageStyle::Photo->value) : null,
            'status' => 'queued',
            'total' => count($validated['assignments']),
        ]);

        foreach ($validated['assignments'] as $assignment) {
            $batch->items()->create([
                'instagram_account_id' => $assignment['account_id'],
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
            'format' => $batch->format,
            'status' => $batch->status,
            'total' => $batch->total,
            'slide_count' => $batch->slide_count,
            'image_style' => $batch->image_style,
            'completed' => $batch->completed,
            'failed' => $batch->failed,
            'created_at' => $batch->created_at?->toIso8601String(),
            'items' => $batch->items->map(fn ($item): array => [
                'id' => $item->id,
                'status' => $item->status,
                'error' => $item->error,
                'account' => [
                    'id' => $item->account?->id,
                    'handle' => $item->account?->displayHandle(),
                ],
                'content' => $item->content ? ContentResource::make($item->content)->resolve() : null,
            ])->values(),
        ];
    }
}
