<?php

use App\Enums\JobLogStatus;
use App\Models\JobLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

test('the page lists only the caller logs and computes their stats', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 200]);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 404, 'error_message' => 'missing']);
    jobLog($other, ['status' => JobLogStatus::Failed, 'http_status' => 503]);

    $this->actingAs($user)->get('/simedia/logs')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('logs')
            ->has('logs.data', 2)
            ->where('stats.total', 2)
            ->where('stats.passed', 1)
            ->where('stats.failed', 1)
            ->where('stats.running', 0)
            ->has('jobOptions', 1));
});

test('status and job filters narrow the rows and keep HTTP codes', function () {
    $user = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Passed, 'http_status' => 200]);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 404, 'job_label' => 'Publish post']);
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => 503, 'job_label' => 'Generate AI text']);

    $this->actingAs($user)->get('/simedia/logs?status=failed&job=Publish+post')
        ->assertInertia(fn (Assert $page) => $page
            ->has('logs.data', 1)
            ->where('logs.data.0.status', 'failed')
            ->where('logs.data.0.http_status', 404)
            ->where('filters.status', 'failed')
            ->where('filters.job', 'Publish post'));
});

test('a null HTTP status stays null in the resource', function () {
    $user = User::factory()->create();
    jobLog($user, ['status' => JobLogStatus::Failed, 'http_status' => null]);

    $this->actingAs($user)->get('/simedia/logs')
        ->assertInertia(fn (Assert $page) => $page->where('logs.data.0.http_status', null));
});

test('the logs UI carries the four states, table, dialog, and navigation item', function () {
    $page = file_get_contents(resource_path('js/pages/logs.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/logs/JobLogDetailDialog.tsx'));
    $nav = file_get_contents(resource_path('js/configs/navConfig.ts'));

    expect($page)->toContain('SimediaEmptyState')
        ->and($page)->toContain('Skeleton')
        ->and($page)->toContain("role='alert'")
        ->and($page)->toContain('Table')
        ->and($page)->toContain('Passed')
        ->and($page)->toContain("entry.http_status ?? '—'")
        ->and($page)->toContain('JobLogDetailDialog')
        ->and($dlg = $dialog)->toContain('Job class')
        ->and($dlg)->toContain('HTTP status')
        ->and($dlg)->toContain('Context')
        ->and($nav)->toContain("label: 'Logs'")
        ->and($nav)->toContain('/simedia/logs');
});
