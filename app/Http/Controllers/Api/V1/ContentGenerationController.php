<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AiGenerationStatus;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreContentGenerationRequest;
use App\Http\Resources\Api\V1\ContentGenerationResource;
use App\Jobs\GenerateContentTextJob;
use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\ContentVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * AI text composition for a content that already exists.
 *
 * The endpoint only creates the row and dispatches the job. The result never becomes the selected
 * version on its own: the operator picks it, exactly as in `narvia-v1`.
 */
class ContentGenerationController extends Controller
{
    public function store(StoreContentGenerationRequest $request, Content $content): JsonResponse
    {
        $this->assertAiEligible($content);

        $validated = $request->validated();
        $version = ContentVersion::query()
            ->where('id', $validated['version_id'])
            ->where('content_id', $content->id)
            ->firstOrFail();

        // Ownership is server-owned and therefore not fillable, so it is set here, never from input.
        $generation = new ContentGeneration;
        $generation->forceFill([
            'content_id' => $content->id,
            'user_id' => $request->user()->id,
            'status' => AiGenerationStatus::Pending,
            'scope' => $validated['scope'],
            'input' => [
                'version_id' => $version->id,
                'scope' => $validated['scope'],
                'instructions' => $validated['instructions'] ?? null,
                'stance' => $validated['stance'] ?? null,
            ],
        ])->save();

        GenerateContentTextJob::dispatch($generation->id);

        return ContentGenerationResource::make($generation)
            ->response()
            ->setStatusCode(202);
    }

    public function show(Request $request, Content $content, ContentGeneration $generation): ContentGenerationResource
    {
        abort_unless($generation->content_id === $content->id, 404);

        return ContentGenerationResource::make($generation);
    }

    /**
     * AI text is available for image, carousel, and Reels drafts that have not been queued for publication.
     */
    protected function assertAiEligible(Content $content): void
    {
        if (! in_array($content->content_type, [ContentType::SingleImage, ContentType::Carousel, ContentType::Reels], true)) {
            throw ValidationException::withMessages([
                'content_type' => 'AI composition is only available for Single Image and Carousel.',
            ]);
        }

        if ($content->status !== ContentStatus::Draft) {
            abort(409, 'AI can only be used on a draft.');
        }

        if ($content->schedules()->exists()) {
            abort(409, 'A content that already has a publication cannot use AI.');
        }
    }
}
