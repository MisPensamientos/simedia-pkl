<?php

use App\Enums\JobLogStatus;
use App\Jobs\RefreshInstagramPostsJob;
use App\Models\JobLog;
use App\Models\User;
use App\Services\Logging\JobLogRecorder;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function fakeQueueJob(object $job, string $uuid, int $attempts = 1): QueueJob
{
    $queueJob = Mockery::mock(QueueJob::class);
    $queueJob->shouldReceive('uuid')->andReturn($uuid);
    $queueJob->shouldReceive('attempts')->andReturn($attempts);
    $queueJob->shouldReceive('payload')->andReturn([
        'displayName' => $job::class,
        'data' => ['command' => serialize($job)],
    ]);
    $queueJob->shouldReceive('getQueue')->andReturn('default');

    return $queueJob;
}

function httpResponse(int $status): Response
{
    return new Response(new PsrResponse($status));
}

test('a successful job records a passed log with its HTTP status and owner', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-1');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-1', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(200)));
    $recorder->onProcessed(new JobProcessed('sync', $queueJob, 12.5));

    $log = JobLog::query()->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Passed)
        ->and($log->http_status)->toBe(200)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->duration_ms)->toBeGreaterThanOrEqual(0)
        ->and($log->job_label)->toBe('Refresh Instagram references');
});

test('a job that saw a 200 then a 404 fails with the failing status', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-2');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-2', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(200)));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(404)));
    $recorder->onFailed(new JobFailed('sync', $queueJob, new RuntimeException('The provider returned no rows.')));

    $log = JobLog::query()->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Failed)
        ->and($log->http_status)->toBe(404)
        ->and($log->error_message)->toContain('no rows');
});

test('a local failure without HTTP keeps the status null', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-3');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-3', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onFailed(new JobFailed('sync', $queueJob, new RuntimeException('FFmpeg failed.')));

    $log = JobLog::query()->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Failed)
        ->and($log->http_status)->toBeNull()
        ->and($log->error_message)->toBe('FFmpeg failed.');
});

test('an HTTP status in the exception message is used without a response event', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-4');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-4', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onFailed(new JobFailed('sync', $queueJob, new RuntimeException('Composio failed (HTTP 503)')));

    expect(JobLog::query()->firstOrFail()->http_status)->toBe(503);
});

test('a database queue id is not mistaken for the job uuid', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $uuid = '11111111-2222-3333-4444-555555555555';
    $queueJob = fakeQueueJob($job, $uuid);
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('database', 'default', 67, $job, json_encode([
        'uuid' => $uuid,
        'displayName' => $job::class,
    ]), null));
    $recorder->onProcessing(new JobProcessing('database', $queueJob));
    $recorder->onProcessed(new JobProcessed('database', $queueJob, 1.0));

    $log = JobLog::query()->firstOrFail();

    expect(JobLog::query()->count())->toBe(1)
        ->and($log->job_uuid)->toBe($uuid)
        ->and($log->status)->toBe(JobLogStatus::Passed);
});

test('a job that ends after an HTTP error is recorded as failed', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-http-error');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-http-error', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(400)));
    $recorder->onProcessed(new JobProcessed('sync', $queueJob, 1.0));

    $log = JobLog::query()->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Failed)
        ->and($log->http_status)->toBe(400)
        ->and($log->error_message)->toContain('HTTP 400');
});

test('a recovered HTTP error followed by a success still passes', function () {
    $user = User::factory()->create();
    $job = new RefreshInstagramPostsJob($user->id, 'Kalteng', false);
    $queueJob = fakeQueueJob($job, 'job-http-recovered');
    $recorder = new JobLogRecorder;

    $recorder->onQueued(new JobQueued('sync', 'default', 'job-http-recovered', $job, json_encode(['displayName' => $job::class]), null));
    $recorder->onProcessing(new JobProcessing('sync', $queueJob));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(503)));
    $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(200)));
    $recorder->onProcessed(new JobProcessed('sync', $queueJob, 1.0));

    expect(JobLog::query()->firstOrFail()->status)->toBe(JobLogStatus::Passed);
});

test('recordSync logs a passed action with its final HTTP status and duration', function () {
    $user = User::factory()->create();
    $recorder = new JobLogRecorder;

    $result = $recorder->recordSync($user->id, 'Refresh news articles', 'National', function () use ($recorder): string {
        $recorder->onHttpResponse(new ResponseReceived(Mockery::mock(Request::class), httpResponse(201)));

        return 'done';
    });

    $log = JobLog::query()->firstOrFail();

    expect($result)->toBe('done')
        ->and($log->status)->toBe(JobLogStatus::Passed)
        ->and($log->http_status)->toBe(201)
        ->and($log->queue)->toBe('sync')
        ->and($log->job_label)->toBe('Refresh news articles')
        ->and($log->subject_label)->toBe('National')
        ->and($log->duration_ms)->not->toBeNull();
});

test('recordSync logs a failed action and rethrows the original error', function () {
    $user = User::factory()->create();
    $recorder = new JobLogRecorder;

    expect(fn () => $recorder->recordSync($user->id, 'Generate template AI', 'cover', function (): void {
        throw new RuntimeException('The provider rejected the request (HTTP 422).');
    }))->toThrow(RuntimeException::class, 'HTTP 422');

    $log = JobLog::query()->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Failed)
        ->and($log->http_status)->toBe(422)
        ->and($log->error_message)->toContain('HTTP 422');
});
