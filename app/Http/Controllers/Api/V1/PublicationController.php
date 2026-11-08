<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PublicationState;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReconcilePublicationRequest;
use App\Http\Requests\Api\V1\ReschedulePublicationRequest;
use App\Http\Resources\Api\V1\PublicationResource;
use App\Models\Schedule;
use App\Services\Publishing\PublicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Publication actions the reader can take.
 *
 * Route binding is owner scoped, so another user's publication is a 404 before any action runs.
 */
class PublicationController extends Controller
{
    public function __construct(private readonly PublicationService $publications) {}

    public function show(Schedule $publication): PublicationResource
    {
        return PublicationResource::make($publication->load(['latestAttempt', 'latestPublishedAttempt']));
    }

    public function cancel(Schedule $publication): JsonResponse
    {
        return PublicationResource::make($this->publications->cancel($publication))
            ->response()
            ->setStatusCode(200);
    }

    public function reschedule(ReschedulePublicationRequest $request, Schedule $publication): JsonResponse
    {
        return PublicationResource::make(
            $this->publications->reschedule($publication, (string) $request->validated('scheduled_at'))
        )->response()->setStatusCode(200);
    }

    public function reconcile(ReconcilePublicationRequest $request, Schedule $publication): JsonResponse
    {
        $schedule = $this->publications->reconcile(
            $publication,
            (string) $request->validated('resolution'),
            $request->validated('external_post_id'),
            $request->validated('publication_url'),
        );

        return PublicationResource::make($schedule->load(['latestAttempt', 'latestPublishedAttempt']))
            ->response()
            ->setStatusCode(200);
    }

    /**
     * The publication list, newest first, filtered by what the caller asks for.
     */
    public function index(Request $request): JsonResponse
    {
        $state = $request->query('state');
        $valid = array_map(fn (PublicationState $case): string => $case->value, PublicationState::cases());

        $query = Schedule::query()
            ->where('user_id', $request->user()->id)
            ->with(['latestAttempt', 'latestPublishedAttempt'])
            ->withCount('attempts')
            ->orderByDesc('created_at');

        if (is_string($state) && in_array($state, $valid, true)) {
            $query->where('state', $state);
        }

        return response()->json([
            'data' => PublicationResource::collection($query->limit(100)->get())->resolve(),
        ]);
    }
}
