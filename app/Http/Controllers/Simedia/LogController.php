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
    public function index(Request $request): Response
    {
        $userId = (int) $request->user()->id;
        $status = $request->query('status');
        $job = $request->query('job');
        $status = is_string($status) && JobLogStatus::tryFrom($status) !== null ? $status : null;
        $job = is_string($job) && $job !== '' ? $job : null;

        $base = JobLog::query()->where('user_id', $userId);

        $logs = (clone $base)
            ->when($status === 'failed', fn ($query) => $query->where(function ($query): void {
                $query->where('status', JobLogStatus::Failed)
                    ->orWhere(fn ($query) => $query->where('status', JobLogStatus::Passed)->where('http_status', '>=', 400));
            }))
            ->when($status === 'passed', fn ($query) => $query
                ->where('status', JobLogStatus::Passed)
                ->where(fn ($query) => $query->whereNull('http_status')->orWhere('http_status', '<', 400)))
            ->when($status !== null && ! in_array($status, ['failed', 'passed'], true), fn ($query) => $query->where('status', $status))
            ->when($job !== null, fn ($query) => $query->where('job_label', $job))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $jobOptions = (clone $base)
            ->select('job_label')
            ->distinct()
            ->orderBy('job_label')
            ->pluck('job_label')
            ->all();

        return Inertia::render('logs', [
            'logs' => JobLogResource::collection($logs)->resolve(),
            'filters' => ['status' => $status, 'job' => $job],
            'jobOptions' => $jobOptions,
        ]);
    }
}
