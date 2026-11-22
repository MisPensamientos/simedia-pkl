<?php

use App\Enums\JobLogStatus;
use App\Models\JobLog;
use App\Models\User;
use App\Services\Templates\TemplateDesignAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function jobLog(User $user, array $overrides = []): JobLog
{
    return JobLog::query()->create(array_merge([
        'user_id' => $user->id,
        'job_uuid' => fake()->uuid(),
        'job_class' => 'App\\Jobs\\PublishPublicationJob',
        'job_label' => 'Publish post',
        'queue' => 'default',
        'status' => JobLogStatus::Passed,
        'http_status' => 200,
        'subject_label' => 'A post',
        'attempts' => 1,
        'duration_ms' => 1200,
        'created_at' => now(),
    ], $overrides));
}

test('a guest is sent to the login page', function () {
    $this->get('/simedia/logs')->assertRedirect('/login');
});

test('the page lists only the caller logs', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 200]);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 404, 'error_message' => 'missing']);
    jobLog($other, ['status' => JobLogStatus::Failed, 'http_status' => 503]);

    $this->actingAs($user)->get('/simedia/logs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('logs')
            ->has('logs', 2)
            ->missing('stats')
            ->has('jobOptions', 1));
});

test('status and job filters narrow the rows and keep HTTP codes', function () {
    $user = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 200]);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 404, 'job_label' => 'Publish post']);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 503, 'job_label' => 'Generate AI text']);

    $this->actingAs($user)->get('/simedia/logs?status=failed&job=Publish+post')
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs', 1)
            ->where('logs.0.status', 'failed')
            ->where('logs.0.http_status', 404)
            ->where('filters.status', 'failed')
            ->where('filters.job', 'Publish post'));
});

test('a null HTTP status stays null in the resource', function () {
    $user = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => null]);

    $this->actingAs($user)->get('/simedia/logs')
        ->assertInertia(fn (Assert $page) => $page->where('logs.0.http_status', null));
});

test('the logs UI is a realtime console with four states and a clear action', function () {
    $page = file_get_contents(resource_path('js/pages/logs.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/logs/JobLogDetailDialog.tsx'));
    $nav = file_get_contents(resource_path('js/configs/navConfig.ts'));

    expect($page)->toContain('usePoll(')
        ->and($page)->toContain('keepAlive: false')
        ->and($page)->toContain('Waiting for job logs…')
        ->and($page)->toContain('Skeleton')
        ->and($page)->toContain("role='alert'")
        ->and($page)->toContain('Live')
        ->and($page)->toContain('Clear')
        ->and($page)->toContain('ScrollArea')
        ->and($page)->toContain('break-words whitespace-pre-wrap')
        ->and($page)->toContain('JobLogDetailDialog')
        ->and($page)->not->toContain('Refresh')
        ->and($page)->not->toContain('TableHeader')
        ->and($dialog)->toContain('Job class')
        ->and($dialog)->toContain('HTTP status')
        ->and($dialog)->toContain('Context')
        ->and($nav)->toContain("label: 'Logs'")
        ->and($nav)->toContain('/simedia/logs');
});

test('clear deletes only the caller job logs', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    jobLog($user);
    jobLog($user);
    jobLog($other);

    $this->actingAs($user)->deleteJson('/api/v1/job-logs')
        ->assertOk()
        ->assertJsonPath('data.deleted', 2);

    expect(JobLog::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(JobLog::query()->where('user_id', $other->id)->count())->toBe(1);
});

test('clear requires authentication', function () {
    $this->deleteJson('/api/v1/job-logs')->assertUnauthorized();
});

test('legacy passed rows with an HTTP error are shown and filtered as failed', function () {
    $user = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 200]);
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 400, 'error_message' => null]);

    $this->actingAs($user)->get('/simedia/logs')
        ->assertInertia(fn (Assert $page) => $page
            ->where('logs.0.http_status', 400)
            ->where('logs.0.status', 'failed')
            ->where('logs.0.error_message', 'The job finished after the provider returned HTTP 400.'));

    $this->actingAs($user)->get('/simedia/logs?status=failed')
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs', 1)
            ->where('logs.0.http_status', 400));

    $this->actingAs($user)->get('/simedia/logs?status=passed')
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs', 1)
            ->where('logs.0.http_status', 200));
});

test('a synchronous AI action is recorded and visible in the console', function () {
    $user = User::factory()->create();
    $analyzer = Mockery::mock(TemplateDesignAnalyzer::class);
    $analyzer->shouldReceive('analyze')->once()->andReturn([
        'name' => 'Reference template',
        'config' => [],
    ]);
    $this->app->instance(TemplateDesignAnalyzer::class, $analyzer);

    $this->actingAs($user)->postJson('/api/v1/templates/analyze', [
        'file' => UploadedFile::fake()->image('reference.png', 1080, 1080),
    ])->assertOk();

    $log = JobLog::query()->where('job_label', 'Generate template AI')->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Passed)
        ->and($log->queue)->toBe('sync')
        ->and($log->duration_ms)->not->toBeNull();

    $this->actingAs($user)->get('/simedia/logs')
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs', 1)
            ->where('logs.0.job_label', 'Generate template AI')
            ->where('logs.0.status', 'passed'));
});

test('a failing synchronous template action is recorded as failed', function () {
    $user = User::factory()->create();
    $analyzer = Mockery::mock(TemplateDesignAnalyzer::class);
    $analyzer->shouldReceive('analyze')->once()->andThrow(new RuntimeException('The vision provider could not be reached.'));
    $this->app->instance(TemplateDesignAnalyzer::class, $analyzer);

    $this->actingAs($user)->postJson('/api/v1/templates/analyze', [
        'file' => UploadedFile::fake()->image('reference.png', 1080, 1080),
    ])->assertStatus(503);

    $log = JobLog::query()->where('job_label', 'Generate template AI')->firstOrFail();

    expect($log->status)->toBe(JobLogStatus::Failed)
        ->and($log->error_message)->toContain('vision provider')
        ->and($log->http_status)->toBe(500);
});
