<?php

namespace App\Http\Controllers\Simedia;

use App\Enums\JobLogStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\JobLogResource;
use App\Models\JobLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LogController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $userId = (int) $request->user()->id;
        $status = $request->query('status');
        $job = $request->query('job');
        $status = is_string($status) && JobLogStatus::tryFrom($status) !== null ? $status : null;
        $job = is_string($job) && $job !== '' ? $job : null;

        $base = JobLog::query()->where('user_id', $userId);

        $logs = (clone $base)
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($job !== null, fn ($query) => $query->where('job_label', $job))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $stats = [
            'total' => (clone $base)->count(),
            'passed' => (clone $base)->where('status', JobLogStatus::Passed->value)->count(),
            'failed' => (clone $base)->where('status', JobLogStatus::Failed->value)->count(),
            'running' => (clone $base)->where('status', JobLogStatus::Running->value)->count(),
        ];

        $jobOptions = (clone $base)
            ->select('job_label')
            ->distinct()
            ->orderBy('job_label')
            ->pluck('job_label')
            ->all();

        return Inertia::render('logs', [
            'logs' => [
                'data' => JobLogResource::collection($logs->getCollection())->resolve(),
                'meta' => [
                    'current_page' => $logs->currentPage(),
                    'last_page' => $logs->lastPage(),
                    'total' => $logs->total(),
                    'per_page' => $logs->perPage(),
                ],
            ],
            'stats' => $stats,
            'filters' => ['status' => $status, 'job' => $job],
            'jobOptions' => $jobOptions,
        ]);
    }
}
